<?php

namespace App\Modules\Purchases;

use App\Modules\Orders\Models\Order;
use App\Modules\Purchases\Models\Purchase;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

/**
 * Service provider modul Purchases. Panel "Sparepart dibeli khusus" di detail pesanan Admin
 * (§16.9, keputusan 5B-3a) diisi dari sini karena Orders tidak boleh bergantung pada Purchases.
 */
class PurchasesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('purchases.order-purchases', function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;

            $view->with('orderPurchases', $order instanceof Order
                ? Purchase::query()->where('order_id', $order->getKey())
                    ->with(['supplier:id,name', 'items.sparePart:id,name'])
                    ->orderByDesc('id')->get()
                : collect());
        });
    }
}
