<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\StaffHome;
use App\Modules\Authentication\TwoFactor\TwoFactorAuthenticator;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran 2FA wajib untuk Owner (Slice 11A). Kode cadangan tampil SEKALI di respons POST
 * (no-store), tidak di-flash dan tidak disimpan polos.
 */
class TwoFactorSetupController extends Controller
{
    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->requiresTwoFactor() || $user->hasTwoFactorEnabled()) {
            return redirect()->to(StaffHome::url($user));
        }

        $secret = $this->twoFactor->beginSetup($user);

        return view('auth.pasang-2fa', [
            'qrSvg' => $this->twoFactor->qrSvg($user),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    public function confirm(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->requiresTwoFactor() || $user->hasTwoFactorEnabled()) {
            return redirect()->to(StaffHome::url($user));
        }

        $request->validate(['code' => ['required', 'string', 'max:10']], ['code.required' => 'Masukkan kode 6 angka dari aplikasi.']);

        $codes = $this->twoFactor->confirm($user, (string) $request->input('code'));
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'Kode salah. Pastikan jam HP otomatis, lalu coba kode terbaru.']);
        }

        app(SecurityAudit::class)->record('account.two_factor_enabled', 'user', (int) $user->id, $user->branch_id, $user);

        return response()
            ->view('auth.kode-cadangan', ['codes' => $codes, 'next' => StaffHome::url($user)])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
