<?php

namespace App\Modules\Warranties;

use App\Modules\Orders\Events\DeviceHandedOver;
use App\Modules\Orders\Events\OrderReceived;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Queries\WarrantySourceLookup;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Modules\Warranties\Queries\CrossBranchWarranty;
use App\Modules\Warranties\Queries\WarrantyBoard;
use App\Modules\Warranties\Services\ClaimService;
use App\Modules\Warranties\Services\WarrantyRecorder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

/**
 * Service provider modul Warranties (Slice 7B). Orders & Payments tidak bergantung pada Warranties:
 * garansi dicatat lewat event (di dalam transaksi pemicu) dan UI diisi lewat view composer.
 */
class WarrantiesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(DeviceHandedOver::class, [WarrantyRecorder::class, 'handle']);
        Event::listen(OrderReceived::class, [ClaimService::class, 'handle']);

        View::composer('warranties.handover-fields', function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;

            $view->with([
                'warrantyRows' => $order instanceof Order && $order->warranty_of_order_id === null ? app(WarrantyBoard::class)->handoverRows($order) : [],
                'dayOptions' => config('warranties.day_options'),
            ]);
        });

        View::composer('warranties.order-panel', function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;
            if (! $order instanceof Order) {
                return;
            }

            // Slice 9B (OD-09 3a): item & nota asal boleh di cabang lain, dibaca lewat jalur lintas cabang.
            $cross = app(CrossBranchWarranty::class);
            $claims = WarrantyClaim::query()->where('claim_order_id', $order->getKey())->with('decider:id,name')->orderBy('id')->get();
            $items = $cross->itemsByIds($claims->pluck('warranty_item_id')->map(fn ($id) => (int) $id)->all());
            $claims->each(fn (WarrantyClaim $claim) => $claim->setRelation('item', $items->get($claim->warranty_item_id)));

            $view->with([
                'claims' => $claims,
                'source' => $order->warranty_of_order_id !== null ? app(WarrantySourceLookup::class)->summary((int) $order->warranty_of_order_id) : null,
                'warrantyItems' => $order->warranty_of_order_id === null ? app(WarrantyBoard::class)->itemsFor((int) $order->getKey()) : collect(),
                'claimHistory' => $order->warranty_of_order_id === null ? $cross->history((int) $order->getKey()) : collect(),
                'ownBranchId' => (int) $order->branch_id,
            ]);
        });

        View::composer('warranties.intake-claim', function (ViewInstance $view): void {
            $source = $view->getData()['warrantyOf'] ?? null;
            if (! $source instanceof Order) {
                return;
            }

            $selected = array_map('intval', (array) old('warranty_claim.items', request()->query('item', [])));

            $view->with([
                'claimItems' => app(WarrantyBoard::class)->itemsFor((int) $source->getKey()),
                'selectedItems' => $selected,
            ]);
        });
    }
}
