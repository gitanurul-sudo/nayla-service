<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\StaffHome;
use App\Modules\Authentication\TwoFactor\TwoFactorAuthenticator;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Langkah kedua login (Slice 11A): kode 6 angka dari aplikasi Authenticator atau kode cadangan.
 * Session hanya menyimpan id akun yang lolos password, berlaku 5 menit; maksimal 5 kode salah per menit.
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_KEY = 'login.two_factor';

    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return $this->expired($request);
        }

        return view('auth.verifikasi-2fa', ['useRecovery' => $request->boolean('cadangan')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->expired($request);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
        ]);

        $throttleKey = 'two-factor|'.$user->getKey();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages(['code' => "Terlalu banyak kode salah. Coba lagi dalam {$seconds} detik."]);
        }

        $recovery = trim((string) ($data['recovery_code'] ?? ''));
        $passed = $recovery !== ''
            ? $this->twoFactor->useRecoveryCode($user, $recovery)
            : $this->twoFactor->verify($user, (string) ($data['code'] ?? ''));

        if (! $passed) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                $recovery !== '' ? 'recovery_code' : 'code' => $recovery !== '' ? 'Kode cadangan salah atau sudah dipakai.' : 'Kode salah atau sudah dipakai. Tunggu kode berikutnya.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget(self::SESSION_KEY);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        if ($recovery !== '') {
            app(SecurityAudit::class)->record('account.two_factor_recovery_used', 'user', (int) $user->id, $user->branch_id, $user);
        }

        $intended = $request->session()->pull('url.intended');

        return redirect()->to(StaffHome::intendedOr($user, $intended));
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || now()->getTimestamp() - (int) ($pending['at'] ?? 0) > self::TTL_SECONDS) {
            return null;
        }

        $user = User::query()->whereKey((int) ($pending['id'] ?? 0))->where('is_active', true)->first();

        return $user?->hasTwoFactorEnabled() ? $user : null;
    }

    private function expired(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login')->withErrors(['email' => 'Sesi verifikasi habis. Masuk lagi.']);
    }
}
