<?php

namespace App\Support\Backup;

use RuntimeException;

/**
 * Enkripsi file backup per potongan 1 MB dengan AES-256-GCM (Slice 11B, keputusan 4a).
 *
 * Format: "NSBK1" + [panjang 4 byte][nonce 12][tag 16][ciphertext] per potongan. AAD tiap potongan
 * memuat nomor urut + penanda potongan terakhir, jadi potongan yang ditukar, dihapus, atau file yang
 * terpotong akan GAGAL dibuka (bukan diam-diam rusak).
 */
final class BackupCipher
{
    public const MAGIC = 'NSBK1';

    private const CHUNK = 1048576;

    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== 32) {
            throw new RuntimeException('BACKUP_KEY harus 32 byte (base64). Buat dengan: php artisan nayla:backup-key');
        }
    }

    public static function fromConfig(): self
    {
        $encoded = (string) config('backup.key');
        $key = $encoded === '' ? false : base64_decode(preg_replace('/^base64:/', '', $encoded), true);

        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('BACKUP_KEY belum diisi atau salah format. Buat dengan: php artisan nayla:backup-key');
        }

        return new self(hash_hkdf('sha256', $key, 32, 'nayla-backup-v1'));
    }

    public function encryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('Tidak bisa membuka file backup.');
        }

        try {
            fwrite($out, self::MAGIC);
            $index = 0;
            $chunk = (string) fread($in, self::CHUNK);
            do {
                $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
                $final = $next === '';
                $nonce = random_bytes(12);
                $tag = '';
                $cipher = openssl_encrypt($chunk, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $this->aad($index, $final));
                if ($cipher === false) {
                    throw new RuntimeException('Enkripsi backup gagal.');
                }
                fwrite($out, pack('N', strlen($cipher)).$nonce.$tag.$cipher);
                $chunk = $next;
                $index++;
            } while (! $final);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('Tidak bisa membuka file backup.');
        }

        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Bukan file backup Nayla Service.');
            }

            $index = 0;
            $sawFinal = false;
            while (($header = fread($in, 4)) !== '' && $header !== false) {
                if ($sawFinal || strlen($header) !== 4) {
                    throw new RuntimeException('File backup rusak.');
                }
                $length = unpack('N', $header)[1];
                $nonce = (string) fread($in, 12);
                $tag = (string) fread($in, 16);
                $cipher = $length > 0 ? (string) fread($in, $length) : '';
                if (strlen($nonce) !== 12 || strlen($tag) !== 16 || strlen($cipher) !== $length) {
                    throw new RuntimeException('File backup terpotong.');
                }

                $final = $this->peekEnd($in);
                $plain = openssl_decrypt($cipher, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $this->aad($index, $final));
                if ($plain === false) {
                    throw new RuntimeException('Backup tidak bisa dibuka: kunci salah atau file diubah.');
                }
                fwrite($out, $plain);
                $sawFinal = $final;
                $index++;
            }

            if (! $sawFinal) {
                throw new RuntimeException('File backup terpotong.');
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** @param resource $handle */
    private function peekEnd($handle): bool
    {
        $byte = fread($handle, 1);
        if ($byte === '' || $byte === false) {
            return true;
        }
        fseek($handle, -1, SEEK_CUR);

        return false;
    }

    private function aad(int $index, bool $final): string
    {
        return self::MAGIC.pack('N', $index).($final ? "\x01" : "\x00");
    }
}
