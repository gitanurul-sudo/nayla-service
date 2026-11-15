<?php

namespace App\Support\Branches\Middleware;

use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use App\Support\Branches\StaffBranchContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware cabang staf (ADR-001 §7.3 A), dipakai sebagai `staff.branch`
 * pada grup /admin/* dan /teknisi/* SETELAH auth, auth.session, dan role:*.
 *
 * Akun tanpa cabang valid dan aktif ditolak dengan pola yang sama seperti akun
 * nonaktif (Fase 1.2): session diakhiri, kembali ke /login dengan pesan umum.
 * Kejadian dicatat tanpa data sensitif (hanya id akun dan kode alasan).
 */
class EnsureStaffBranch
{
    public const MESSAGE = 'Akun Anda belum dapat mengakses sistem. Hubungi Admin.';

    public function __construct(private readonly StaffBranchContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->context->branch();
        } catch (StaffBranchUnavailable $e) {
            Log::warning('Akses staf ditolak: cabang tidak valid.', [
                'user_id' => $request->user()?->getAuthIdentifier(),
                'reason' => $e->reason,
                'path' => $request->path(),
            ]);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => self::MESSAGE]);
        }

        return $next($request);
    }
}
