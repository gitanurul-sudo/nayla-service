<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Buat, pangkas, dan pulihkan backup (Slice 11B, keputusan 3a 4a; SRS §16.14).
 *
 * Isi zip: database.sql, files/ (disk local = storage/app/private), manifest.json. Zip dienkripsi
 * BackupCipher; file sementara selalu dihapus walau gagal.
 */
final class BackupManager
{
    public const EXTENSION = 'nsbk';

    private const NAME_PATTERN = '/^nayla-backup-(\d{8})-(\d{6})\.nsbk$/';

    public function __construct(private readonly DatabaseDumper $dumper) {}

    /** @return array{path: string, size: int, tables: int, rows: int, files: int} */
    public function create(?CarbonImmutable $at = null): array
    {
        $cipher = BackupCipher::fromConfig();
        $at ??= CarbonImmutable::now('Asia/Jakarta');
        $dir = $this->directory();
        $work = $dir.DIRECTORY_SEPARATOR.'.tmp-'.Str::random(12);
        File::ensureDirectoryExists($work);

        try {
            $sql = $work.DIRECTORY_SEPARATOR.'database.sql';
            $counts = $this->dumper->dump($sql);

            $zipPath = $work.DIRECTORY_SEPARATOR.'backup.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak bisa membuat zip backup.');
            }
            $zip->addFile($sql, 'database.sql');
            $files = $this->addPrivateFiles($zip);
            $zip->addFromString('manifest.json', json_encode([
                'app' => 'nayla-service',
                'format' => 1,
                'created_at' => $at->toIso8601String(),
                'database_sha256' => hash_file('sha256', $sql),
                'tables' => $counts,
                'files' => $files,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $zip->close();

            $target = $dir.DIRECTORY_SEPARATOR.'nayla-backup-'.$at->format('Ymd-His').'.'.self::EXTENSION;
            $cipher->encryptFile($zipPath, $target);
        } finally {
            File::deleteDirectory($work);
        }

        return [
            'path' => $target,
            'size' => (int) filesize($target),
            'tables' => count($counts),
            'rows' => array_sum($counts),
            'files' => $files,
        ];
    }

    /**
     * Retensi: simpan backup terbaru per hari untuk N hari terakhir yang punya backup, dan backup
     * terbaru per bulan untuk M bulan terakhir; sisanya dihapus.
     *
     * @return list<string> file yang dihapus
     */
    public function prune(?int $keepDaily = null, ?int $keepMonthly = null): array
    {
        $keep = self::keep(
            $this->list(),
            $keepDaily ?? (int) config('backup.keep_daily'),
            $keepMonthly ?? (int) config('backup.keep_monthly'),
        );

        $deleted = [];
        foreach (array_keys($this->list()) as $name) {
            if (! in_array($name, $keep, true)) {
                File::delete($this->directory().DIRECTORY_SEPARATOR.$name);
                $deleted[] = $name;
            }
        }

        return $deleted;
    }

    /**
     * Buka backup ke folder sementara (dekripsi + cek sha256), jalankan callback, lalu bersihkan.
     *
     * @template T
     *
     * @param  callable(string $sqlPath, string $filesDir, array<string, mixed> $manifest): T  $callback
     * @return T
     */
    public function open(string $backupPath, callable $callback): mixed
    {
        $cipher = BackupCipher::fromConfig();
        $work = $this->directory().DIRECTORY_SEPARATOR.'.restore-'.Str::random(12);
        File::ensureDirectoryExists($work);

        try {
            $zipPath = $work.DIRECTORY_SEPARATOR.'backup.zip';
            $cipher->decryptFile($backupPath, $zipPath);

            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('Isi backup rusak.');
            }
            $extract = $work.DIRECTORY_SEPARATOR.'content';
            foreach (range(0, $zip->numFiles - 1) as $i) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, ':')) {
                    throw new RuntimeException('Isi backup tidak valid.');
                }
            }
            $zip->extractTo($extract);
            $zip->close();

            $manifest = json_decode((string) file_get_contents($extract.DIRECTORY_SEPARATOR.'manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            $sql = $extract.DIRECTORY_SEPARATOR.'database.sql';
            if (! hash_equals((string) $manifest['database_sha256'], (string) hash_file('sha256', $sql))) {
                throw new RuntimeException('Dump database di backup tidak cocok dengan manifest.');
            }

            return $callback($sql, $extract.DIRECTORY_SEPARATOR.'files', $manifest);
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Nama backup yang disimpan: terbaru per hari untuk N hari terakhir + terbaru per bulan untuk
     * M bulan terakhir. Dipakai untuk folder lokal dan salinan luar server.
     *
     * @param  array<string, string>  $backups  nama => cap waktu, terbaru dulu (lihat list())
     * @return list<string>
     */
    public static function keep(array $backups, int $daily, int $monthly): array
    {
        $byDay = [];
        $byMonth = [];
        foreach ($backups as $name => $stamp) {
            $byDay[substr($stamp, 0, 8)] ??= $name;
            $byMonth[substr($stamp, 0, 6)] ??= $name;
        }

        return array_values(array_unique(array_merge(
            array_slice(array_values($byDay), 0, max(0, $daily)),
            array_slice(array_values($byMonth), 0, max(0, $monthly)),
        )));
    }

    /** @return array<string, string> nama file => cap waktu (YmdHis), terbaru dulu */
    public function list(): array
    {
        return self::sortByStamp(array_map(fn ($file) => $file->getFilename(), File::files($this->directory())));
    }

    /**
     * @param  iterable<string>  $names
     * @return array<string, string> nama => cap waktu (YmdHis), terbaru dulu; nama lain diabaikan
     */
    public static function sortByStamp(iterable $names): array
    {
        $found = [];
        foreach ($names as $name) {
            if (preg_match(self::NAME_PATTERN, $name, $m) === 1) {
                $found[$name] = $m[1].$m[2];
            }
        }
        arsort($found);

        return $found;
    }

    public function directory(): string
    {
        $dir = (string) config('backup.path');
        File::ensureDirectoryExists($dir);

        return rtrim($dir, '\\/');
    }

    private function addPrivateFiles(ZipArchive $zip): int
    {
        $root = rtrim(storage_path('app/private'), '\\/');
        if (! is_dir($root)) {
            return 0;
        }

        $count = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if ($relative === '.gitignore') {
                continue;
            }
            $zip->addFile($file->getPathname(), 'files/'.$relative);
            $count++;
        }

        return $count;
    }
}
