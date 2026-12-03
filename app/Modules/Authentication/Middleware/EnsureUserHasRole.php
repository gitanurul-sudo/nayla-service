<?php

namespace App\Modules\Authentication\Middleware;

use App\Modules\Users\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi area berdasarkan role, dipakai sebagai `role:admin` / `role:teknisi`
 * setelah middleware `auth` (SRS §9.3, §16.15: otorisasi wajib di backend).
 *
 * - Role tidak sesuai -> 403.
 * - Akun yang dinonaktifkan saat masih login -> session diakhiri, kembali ke login.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Akun Anda tidak aktif. Hubungi Admin.']);
        }

        // Slice 10B: password sementara dari Owner wajib diganti sebelum memakai sistem.
        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        // Slice 11A: Owner wajib memasang 2FA sebelum memakai sistem.
        if ($user->requiresTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        $allowed = array_filter(array_map(fn (string $role) => Role::tryFrom($role), $roles));

        abort_unless($user->hasRole(...$allowed), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
