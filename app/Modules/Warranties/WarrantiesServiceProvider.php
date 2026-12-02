<?php

namespace App\Modules\Warranties;

use App\Modules\Orders\Events\DeviceHandedOver;
use App\Modules\Orders\Events\OrderReceived;
use App\Modules\Orders\Models\Order;
use App\Modules\Warranties\Models\WarrantyClaim;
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

            $claims = WarrantyClaim::query()->where('claim_order_id', $order->getKey())
                ->with(['item:id,order_id,label,days,ends_on', 'decider:id,name'])->orderBy('id')->get();

            $view->with([
                'claims' => $claims,
                'source' => $order->warranty_of_order_id !== null ? $order->warrantyOf()->first(['id', 'order_number']) : null,
                'warrantyItems' => $order->warranty_of_order_id === null ? app(WarrantyBoard::class)->itemsFor((int) $order->getKey()) : collect(),
                'claimHistory' => WarrantyClaim::query()
                    ->whereIn('warranty_item_id', fn ($q) => $q->select('id')->from('warranty_items')->where('order_id', $order->getKey()))
                    ->with('claimOrder:id,order_number')->orderBy('id')->get(['id', 'claim_order_id', 'warranty_item_id', 'claim_number', 'decision']),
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
