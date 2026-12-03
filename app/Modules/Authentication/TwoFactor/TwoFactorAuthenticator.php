<?php

namespace App\Modules\Authentication\TwoFactor;

use App\Modules\Users\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * 2FA TOTP Owner (Slice 11A; keputusan 1b 2a 3a).
 *
 * - Secret & kode cadangan disimpan terenkripsi (cast `encrypted`); kode cadangan disimpan
 *   sebagai HMAC, bentuk polos hanya tampil sekali.
 * - Kode TOTP yang sudah dipakai ditolak (two_factor_last_step) agar tidak bisa di-replay.
 */
class TwoFactorAuthenticator
{
    public const ISSUER = 'Nayla Service';

    public const RECOVERY_CODE_COUNT = 8;

    /** Toleransi jam HP: ±1 langkah (30 detik). */
    private const WINDOW = 1;

    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Google2FA $google2fa) {}

    /** Secret untuk pendaftaran; dipakai ulang sampai dikonfirmasi agar refresh halaman tidak mengganti QR. */
    public function beginSetup(User $user): string
    {
        if ($user->two_factor_secret === null) {
            $user->forceFill([
                'two_factor_secret' => $this->google2fa->generateSecretKey(32),
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_step' => null,
            ])->save();
        }

        return (string) $user->two_factor_secret;
    }

    public function qrSvg(User $user): string
    {
        $url = $this->google2fa->getQRCodeUrl(self::ISSUER, $user->email, (string) $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /**
     * Konfirmasi pendaftaran. Mengembalikan kode cadangan polos (tampil sekali) atau null bila kode salah.
     *
     * @return list<string>|null
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || ! $this->verify($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /** Cek kode 6 angka; kode yang sama/lebih lama dari yang terakhir dipakai ditolak. */
    public function verify(User $user, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($code) !== 6 || $user->two_factor_secret === null) {
            return false;
        }

        return DB::transaction(function () use ($user, $code) {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $step = $this->google2fa->verifyKeyNewer(
                (string) $locked->two_factor_secret, $code, $locked->two_factor_last_step ?? 0, self::WINDOW
            );

            if ($step === false) {
                return false;
            }

            $locked->forceFill(['two_factor_last_step' => (int) $step])->save();
            $user->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** Pakai satu kode cadangan (sekali pakai). */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);

        return DB::transaction(function () use ($user, $hash) {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $codes = $locked->two_factor_recovery_codes ?? [];
            $remaining = array_values(array_filter($codes, fn (string $stored) => ! hash_equals($stored, $hash)));

            if (count($remaining) === count($codes)) {
                return false;
            }

            $locked->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $user->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** @return list<string> kode polos, hanya untuk ditampilkan sekali */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = $this->randomChunk(5).'-'.$this->randomChunk(5);
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $code) => $this->hashRecoveryCode($code), $codes),
        ])->save();

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** Matikan 2FA (lewat artisan saat HP & kode cadangan hilang). */
    public function reset(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    private function hashRecoveryCode(string $code): string
    {
        $normalized = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    private function randomChunk(int $length): string
    {
        $chunk = '';
        $max = strlen(self::RECOVERY_ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $chunk .= self::RECOVERY_ALPHABET[random_int(0, $max)];
        }

        return $chunk;
    }
}
