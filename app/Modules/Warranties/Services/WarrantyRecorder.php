<?php

namespace App\Modules\Warranties\Services;

use App\Modules\Orders\Events\DeviceHandedOver;
use App\Modules\Warranties\Enums\WarrantyKind;
use App\Modules\Warranties\Models\WarrantyItem;
use App\Modules\Warranties\Queries\WarrantyBoard;

/**
 * Simpan masa garansi per item saat HP diserahkan (§14.3.1–§14.3.4; OD-18; keputusan 7-3a).
 * Berjalan di dalam transaksi serah terima. Pilihan di luar daftar → default. 0 hari → tanpa
 * garansi (tidak dicatat). Pesanan klaim tidak membuat garansi baru (klaim tidak memperpanjang).
 */
class WarrantyRecorder
{
    public function __construct(private readonly WarrantyBoard $board) {}

    public function handle(DeviceHandedOver $event): void
    {
        $order = $event->order;
        if ($order->warranty_of_order_id !== null || WarrantyItem::query()->where('order_id', $order->getKey())->exists()) {
            return;
        }

        $options = array_map('intval', config('warranties.day_options'));
        $start = $event->handover->handed_at->copy()->setTimezone(config('orders.number_timezone'))->startOfDay()->toImmutable();

        foreach ($this->board->handoverRows($order) as $row) {
            $choice = $event->warrantyChoices[$row['key']] ?? null;
            $days = is_numeric($choice) && in_array((int) $choice, $options, true) ? (int) $choice : $row['default'];

            if ($days < 1) {
                continue;
            }

            WarrantyItem::query()->create([
                'order_id' => $order->getKey(),
                'kind' => $row['spare_part_id'] === null ? WarrantyKind::Jasa : WarrantyKind::Sparepart,
                'spare_part_id' => $row['spare_part_id'],
                'label' => mb_substr($row['label'], 0, 150),
                'quantity' => $row['quantity'],
                'days' => $days,
                'starts_on' => $start->toDateString(),
                'ends_on' => $start->addDays($days)->toDateString(),
            ]);
        }
    }
}
