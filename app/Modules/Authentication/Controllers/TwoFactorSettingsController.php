<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\TwoFactor\TwoFactorAuthenticator;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Halaman Keamanan Owner (Slice 11A): status 2FA + buat ulang kode cadangan (butuh password).
 * 2FA Owner tidak bisa dimatikan dari web; HP hilang tanpa kode cadangan -> artisan nayla:two-factor-reset.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('owner.keamanan', [
            'enabledAt' => $user->two_factor_confirmed_at,
            'remaining' => $this->twoFactor->remainingRecoveryCodes($user),
        ]);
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
