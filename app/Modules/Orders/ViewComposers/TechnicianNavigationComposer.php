<?php

namespace App\Modules\Orders\ViewComposers;

use App\Modules\Orders\Queries\TechnicianWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Jumlah antrean aktif di sidebar layout Teknisi (FR-TEK-ANT-08). Satu COUNT
 * ber-index per halaman; tidak di-cache agar tidak basi setelah penugasan diganti.
 */
final class TechnicianNavigationComposer
{
    public const VIEW = 'teknisi.layout';

    public function __construct(private readonly Request $request, private readonly TechnicianWorkload $workload) {}

    public function compose(View $view): void
    {
        $user = $this->request->user();

        $view->with('queueCount', $user ? $this->workload->activeCount($user) : 0);
    }
}
