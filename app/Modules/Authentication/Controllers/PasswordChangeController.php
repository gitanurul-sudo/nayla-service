<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\StaffHome;
use App\Modules\Users\Console\StaffPassword;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ganti password sendiri (Slice 10B; keputusan 1a 2a 5a). Wajib setelah akun dibuat / di-reset
 * Owner (must_change_password); juga dipakai Owner untuk ganti password sendiri.
 * Sesi lain akun ini berakhir (hash berubah); sesi ini diperbarui agar tetap masuk.
 */
class PasswordChangeController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.ganti-password', [
            'forced' => (bool) $request->user()->must_change_password,
            'minLength' => StaffPassword::MIN_LENGTH,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', StaffPassword::rule()],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $user->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();
        // auth.session membandingkan hash ini; diperbarui agar sesi ini tidak ikut berakhir.
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        app(SecurityAudit::class)->record('account.password_changed', 'user', (int) $user->id, $user->branch_id, $user);

        return redirect()->to(StaffHome::url($user))->with('status', 'Password berhasil diganti.');
    }
}
