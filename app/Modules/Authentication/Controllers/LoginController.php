<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\Requests\LoginRequest;
use App\Modules\Authentication\StaffHome;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Portal login tunggal untuk Admin dan Teknisi (SRS §9.3, §16.3).
 */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        // Mencegah session fixation.
        $request->session()->regenerate();

        // Slice 11A: password benar belum cukup bila 2FA aktif; login baru terjadi setelah kode benar.
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'id' => (int) $user->getKey(),
                'at' => now()->getTimestamp(),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        // "Ingat saya" hanya untuk akun toko (admin/teknisi). Owner selalu login ulang + 2FA.
        Auth::guard('web')->login($user, $request->boolean('remember') && ! $user->requiresTwoFactor());

        $intended = $request->session()->pull('url.intended');

        return redirect()->to(StaffHome::intendedOr($request->user(), $intended));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Akun toko dipakai bersama di PC & HP toko: keluar di satu perangkat tidak membatalkan
        // "ingat saya" di perangkat lain (logout() biasa mengganti remember_token semua perangkat).
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Setelah logout kembali ke homepage Customer (halaman publik default).
        return redirect()->to('/');
    }
}
