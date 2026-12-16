<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\TwoFactor\TwoFactorAuthenticator;
use App\Modules\Users\Queries\ActiveSessions;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Halaman Keamanan Owner (Slice 11A): status 2FA + buat ulang kode cadangan (butuh password).
 * 2FA Owner tidak bisa dimatikan dari web. Atur ulang (Slice 13A) = ganti ke QR baru (mis. dipasang di dua HP),
 * wajib password + kode 2FA saat ini; HP hilang tanpa kode cadangan -> artisan nayla:two-factor-reset.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    public function show(Request $request, ActiveSessions $sessions): View
    {
        $user = $request->user();

        return view('owner.keamanan', [
            'enabledAt' => $user->two_factor_confirmed_at,
            'remaining' => $this->twoFactor->remainingRecoveryCodes($user),
            'sessions' => $sessions->forUser((int) $user->id, $request->session()->getId()),
        ]);
    }

    /**
     * Keluarkan semua perangkat lain (mis. HP hilang). Butuh password. Hash password diperbarui
     * sehingga middleware auth.session memutus sesi lain, lalu baris sesinya ikut dihapus.
     */
    public function endOtherSessions(Request $request, ActiveSessions $sessions): RedirectResponse
    {
        $data = $request->validateWithBag('sessions', [
            'current_password' => ['required', 'string', 'current_password:web'],
        ], [
            'current_password.current_password' => 'Password salah.',
            'current_password.required' => 'Masukkan password.',
        ]);

        $user = $request->user();
        Auth::guard('web')->logoutOtherDevices($data['current_password']);
        $ended = $sessions->endOthers((int) $user->id, $request->session()->getId());
        app(SecurityAudit::class)->record('account.other_sessions_ended', 'user', (int) $user->id, $user->branch_id, $user);

        return redirect()->route('owner.keamanan')
            ->with('status', $ended > 0 ? "{$ended} perangkat lain sudah dikeluarkan." : 'Perangkat lain sudah dikeluarkan.');
    }

    /**
     * Atur ulang 2FA: hapus kunci lama lalu langsung ke halaman pasang (QR baru). Butuh password dan kode
     * dari aplikasi authenticator (atau kode cadangan), agar sesi yang tertinggal terbuka tidak cukup.
     */
    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('reset', [
            'current_password' => ['required', 'string', 'current_password:web'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'current_password.current_password' => 'Password salah.',
            'current_password.required' => 'Masukkan password.',
            'code.required' => 'Masukkan kode 6 digit dari aplikasi authenticator.',
        ]);

        $user = $request->user();
        $code = preg_replace('/\s+/', '', $data['code']);
        $valid = preg_match('/^[0-9]{6}$/', $code) === 1
            ? $this->twoFactor->verify($user, $code)
            : $this->twoFactor->useRecoveryCode($user, $code);
        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai.'])->errorBag('reset');
        }

        $this->twoFactor->reset($user);
        app(SecurityAudit::class)->record('account.two_factor_reset', 'user', (int) $user->id, $user->branch_id, $user);

        return redirect()->route('two-factor.setup')
            ->with('status', '2FA lama sudah dihapus. Scan QR baru ini (boleh di dua HP sekaligus), lalu masukkan kodenya.');
    }

    public function regenerate(Request $request): Response
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'current_password:web']],
            ['current_password.current_password' => 'Password salah.', 'current_password.required' => 'Masukkan password.']
        );

        $user = $request->user();
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        app(SecurityAudit::class)->record('account.two_factor_codes_regenerated', 'user', (int) $user->id, $user->branch_id, $user);

        return response()
            ->view('owner.kode-cadangan', ['codes' => $codes])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
