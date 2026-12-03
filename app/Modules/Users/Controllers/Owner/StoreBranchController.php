<?php

namespace App\Modules\Users\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Support\Audit\SecurityAudit;
use App\Support\Branches\Branch;
use App\Support\Branches\BranchActivation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Toko di area Owner (Slice 10B, keputusan 4a): ubah alamat, aktifkan / nonaktifkan dengan syarat
 * yang sama seperti `nayla:branch-activate` (BranchActivation). Konfirmasi wajib dicentang.
 */
class StoreBranchController extends Controller
{
    public function index(BranchActivation $activation): View
    {
        $branches = Branch::query()->orderBy('code')->get(['id', 'code', 'name', 'address', 'is_active']);

        return view('owner.cabang', [
            'branches' => $branches,
            'blockers' => $branches->mapWithKeys(fn (Branch $branch) => [$branch->id => $branch->is_active
                ? $activation->deactivationReasons($branch)
                : $activation->activationReasons($branch)]),
        ]);
    }

    public function address(Request $request, Branch $branch): RedirectResponse
    {
        $data = $request->validate(['address' => ['required', 'string', 'max:255']]);
        $branch->forceFill(['address' => preg_replace('/\s+/u', ' ', trim($data['address']))])->save();
        app(SecurityAudit::class)->record('branch.address_updated', 'branch', (int) $branch->id, (int) $branch->id, $request->user());

        return redirect()->route('owner.cabang')->with('status', "Alamat {$branch->code} disimpan.");
    }

    public function status(Request $request, Branch $branch, BranchActivation $activation): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean'], 'confirm' => ['accepted']], [
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);
        $active = (bool) $data['active'];
        $result = $activation->set($branch, $active, $request->user());

        if ($result['status'] === 'blocked') {
            return redirect()->route('owner.cabang')->withErrors(['branch_'.$branch->id => $result['reasons']]);
        }

        return redirect()->route('owner.cabang')->with('status', match (true) {
            $result['status'] === 'unchanged' => "Status {$branch->code} tidak berubah.",
            $active => "{$branch->code} aktif: tampil di pilihan toko konsultasi, Admin toko bisa masuk.",
            default => "{$branch->code} dinonaktifkan: staf toko tidak bisa masuk, toko hilang dari pilihan konsultasi.",
        });
    }
}
