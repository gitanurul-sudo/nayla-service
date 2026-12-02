<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderDeviceAccess;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use RuntimeException;

/**
 * Satu-satunya jalur tulis/baca nilai akses perangkat (G1, G1a, TS-1, TS-2-B).
 *
 * - Enkripsi AES-256-GCM dengan DEVICE_SECRET_KEY (bukan APP_KEY); DB hanya ciphertext.
 * - Nilai tidak pernah dicatat ke log, riwayat, atau exception message.
 * - clear(): ciphertext NULL + cleared_at. Salinan di backup DB tetap ada sampai
 *   kedaluwarsa (konsekuensi TS-2-B diterima pemilik) — jangan sebut "terhapus permanen".
 * - Otorisasi siapa boleh melihat = OrderPolicy (3.2.6/3.2.7), bukan di sini.
 */
class DeviceAccessVault
{
    public const CIPHER = 'aes-256-gcm';

    public const AUDIT_SUBJECT = 'order';

    public const AUDIT_VIEWED = 'device_access.viewed';

    public const AUDIT_CLEARED = 'device_access.cleared';

    private ?Encrypter $encrypter = null;

    public function __construct(
        private readonly ?string $key,
        private readonly ?string $appKey,
    ) {}

    public function record(Order $order, DeviceAccessMethod $method, ?string $secret, int $recordedBy): OrderDeviceAccess
    {
        $secret = $secret === null || $secret === '' ? null : $secret;
        $this->assertSecretMatchesMethod($method, $secret);

        $access = new OrderDeviceAccess;
        $access->forceFill([
            'order_id' => $order->getKey(),
            'method' => $method,
            'secret' => $secret === null ? null : $this->encrypter()->encryptString($secret),
            'recorded_by' => $recordedBy,
        ])->save();

        return $access;
    }

    /** Nilai asli, atau null bila metode tanpa rahasia / sudah dikosongkan. */
    public function reveal(OrderDeviceAccess $access): ?string
    {
        return $access->secret === null ? null : $this->encrypter()->decryptString($access->secret);
    }

    /**
     * Aksi "lihat" dari UI: mengembalikan nilai DAN mencatat audit keamanan tanpa
     * nilai (TS-3, AC-57). Otorisasi dilakukan pemanggil sebelum ini.
     */
    public function revealFor(Order $order, Authenticatable $actor): ?string
    {
        $access = $order->deviceAccess;

        if ($access === null || $access->secret === null) {
            return null;
        }

        app(SecurityAudit::class)->record(self::AUDIT_VIEWED, self::AUDIT_SUBJECT, (int) $order->getKey(), (int) $order->branch_id, $actor);

        return $this->reveal($access);
    }

    /**
     * Kosongkan nilai saat pesanan terminal + catat audit tanpa nilai (G1, TS-3, AC-53).
     * Dipanggil di dalam transaksi StatusTransitionService.
     */
    public function clearFor(Order $order, Authenticatable $actor): void
    {
        $access = $order->deviceAccess()->first();

        if ($access === null || $access->cleared_at !== null) {
            return;
        }

        $hadSecret = $access->secret !== null;
        $this->clear($access);

        if ($hadSecret) {
            app(SecurityAudit::class)->record(self::AUDIT_CLEARED, self::AUDIT_SUBJECT, (int) $order->getKey(), (int) $order->branch_id, $actor);
        }
    }

    /** Dipanggil di transaksi transisi ke status terminal (G1, AC-53). */
    public function clear(OrderDeviceAccess $access): void
    {
        if ($access->cleared_at !== null) {
            return;
        }

        $access->forceFill(['secret' => null, 'cleared_at' => Carbon::now()])->save();
    }

    /** Pola = urutan titik grid 3×3 (1–9), 4–9 titik, tanpa titik berulang (TS-1). */
    public static function isValidPattern(string $value): bool
    {
        if (preg_match('/^[1-9](-[1-9]){3,8}$/', $value) !== 1) {
            return false;
        }

        $dots = explode('-', $value);

        return count($dots) === count(array_unique($dots));
    }

    private function assertSecretMatchesMethod(DeviceAccessMethod $method, ?string $secret): void
    {
        if (! $method->requiresSecret()) {
            if ($secret !== null) {
                throw new InvalidArgumentException("Metode {$method->value} tidak menyimpan nilai rahasia.");
            }

            return;
        }

        $valid = match ($method) {
            DeviceAccessMethod::Pin => $secret !== null && preg_match('/^\d{4,16}$/', $secret) === 1,
            DeviceAccessMethod::Pola => $secret !== null && self::isValidPattern($secret),
            DeviceAccessMethod::Password => $secret !== null && mb_strlen($secret) <= 255,
            default => false,
        };

        if (! $valid) {
            // Pesan sengaja tanpa nilai rahasia.
            throw new InvalidArgumentException("Nilai {$method->label()} tidak valid.");
        }
    }

    private function encrypter(): Encrypter
    {
        return $this->encrypter ??= new Encrypter($this->parseKey(), self::CIPHER);
    }

    private function parseKey(): string
    {
        if ($this->key === null || $this->key === '') {
            throw new RuntimeException('DEVICE_SECRET_KEY belum diatur. Buat dengan: php artisan nayla:device-key');
        }

        if ($this->key === $this->appKey) {
            throw new RuntimeException('DEVICE_SECRET_KEY wajib berbeda dari APP_KEY (TS-2-B).');
        }

        $raw = str_starts_with($this->key, 'base64:') ? base64_decode(substr($this->key, 7), true) : false;

        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('DEVICE_SECRET_KEY harus format base64:<32 byte>.');
        }

        return $raw;
    }
}
