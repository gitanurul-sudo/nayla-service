<?php

namespace App\Modules\Payments;

use App\Modules\Orders\Models\Order;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\Billing;
use App\Modules\Payments\Queries\PublicPaymentSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewInstance;

/**
 * Service provider modul Payments (Slice 6). Orders & Tracking tidak boleh bergantung pada
 * Payments, jadi panel pembayaran/serah terima dan ringkasan publik diisi lewat view composer.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('payments.admin-panel', function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;
            if (! $order instanceof Order) {
                return;
            }

            $view->with([
                'billing' => app(Billing::class)->summary($order),
                'payments' => Payment::query()->where('order_id', $order->getKey())->with('recorder:id,name')->orderBy('paid_at')->orderBy('id')->get(),
                'handover' => $order->handover()->with('handler:id,name')->first(),
                'paymentMethods' => PaymentMethod::cases(),
                'paymentToken' => (string) Str::uuid(),
                'refundToken' => (string) Str::uuid(),
                'nowLocal' => CarbonImmutable::now(config('orders.number_timezone'))->format('Y-m-d\TH:i'),
            ]);
        });

        View::composer('payments.public-summary', function (ViewInstance $view): void {
            $order = $view->getData()['order'] ?? null;

            $view->with('paymentSummary', $order instanceof Order ? app(PublicPaymentSummary::class)->for($order) : null);
        });
    }
}
