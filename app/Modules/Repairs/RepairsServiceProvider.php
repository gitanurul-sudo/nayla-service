<?php

namespace App\Modules\Repairs;

use App\Modules\Orders\Models\Order;
use App\Modules\Repairs\Queries\RepairBoard;
use App\Modules\Repairs\Requests\StorePartUsageRequest;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewInstance;

/**
 * Service provider modul Repairs (Slice 5B). Orders & Diagnosis tidak boleh bergantung pada
 * Repairs, jadi panel perbaikan di halaman mereka diisi lewat view composer dari sini.
 */
class RepairsServiceProvider extends ServiceProvider
{
    public const PANEL_VIEWS = ['repairs.technician-panel', 'repairs.admin-panel'];

    public function boot(): void
    {
        View::composer(self::PANEL_VIEWS, function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;
            if (! $order instanceof Order) {
                return;
            }

            $board = app(RepairBoard::class);
            $view->with($board->panel($order) + [
                'partOptions' => $board->partOptions($order),
                'usageToken' => (string) Str::uuid(),
                'maxUsageItems' => StorePartUsageRequest::MAX_ITEMS,
            ]);
        });

        // Laporan kerusakan tambahan di halaman review diagnosis/penawaran Admin (§16.6).
        View::composer(['repairs.extra-damage-alert', 'admin.diagnosis._quote'], function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;
            $report = $order instanceof Order ? app(RepairBoard::class)->latestExtraDamage($order) : null;

            $view->with(['extraDamage' => $report, 'extraDamageNote' => $report?->note]);
        });

        View::composer('repairs.admin-attention', function (ViewInstance $view): void {
            $board = app(RepairBoard::class);
            $view->with([
                'awaitingCount' => $board->awaitingCheck()->count(),
                'extraDamageCount' => $board->extraDamagePending()->count(),
            ]);
        });
    }
}
