<?php

namespace App\Support\Branches\Middleware;

use App\Support\Branches\Branch;
use App\Support\Branches\Contracts\OverseesAllBranches;
use App\Support\Branches\OwnerBranchContext;
use App\Support\Http\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route stok Owner per toko (/owner/toko/{branch}/..., Slice 13A keputusan 3a).
 *
 * Dijalankan SEBELUM SubstituteBindings (priority list di bootstrap/app.php) agar model ber-cabang
 * di URL (pembelian, retur, transfer) dicari di dalam konteks toko ini. Parameter {branch} dibaca
 * mentah (kode toko), dicocokkan ke cabang AKTIF, lalu dibuang dari parameter route agar tidak
 * ikut masuk ke argumen controller.
 */
final class OwnerActsForBranch
{
    public function __construct(
        private readonly OwnerBranchContext $owner,
        private readonly Workspace $workspace,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof OverseesAllBranches || ! $user->overseesAllBranches()) {
            abort(403);
        }

        $route = $request->route();
        $branch = Branch::query()->where('code', (string) $route->parameter('branch'))->where('is_active', true)->first();
        abort_if($branch === null, 404);
        $route->forgetParameter('branch');

        $this->workspace->actAsOwner($branch);

        return $this->owner->act($branch, fn () => $next($request));
    }
}
