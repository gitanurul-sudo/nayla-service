<?php

namespace App\Modules\Tracking\Services;

use App\Modules\Orders\Models\Order;
use App\Modules\Tracking\Models\OrderPublication;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin mempublikasikan status pesanan saat ini (+ catatan publik opsional) agar terlihat pelanggan
 * (Slice 4, keputusan 2a). Status yang dipublikasikan = status pesanan saat tombol ditekan, dibaca
 * ulang dengan kunci baris agar tidak mempublikasikan status basi.
 */
class PublicationService
{
    public function publish(Order $order, ?string $note, User $admin): OrderPublication
    {
        $note = $note !== null && trim($note) !== '' ? preg_replace('/\s+/u', ' ', trim($note)) : null;

        return DB::transaction(function () use ($order, $note, $admin) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $last = OrderPublication::query()->where('order_id', $order->getKey())->latest('id')->first();
            if ($last !== null && $last->service_status === $order->service_status && $note === null) {
                throw ValidationException::withMessages([
                    'public_note' => 'Status ini sudah dipublikasikan. Tambahkan catatan bila ingin memberi update baru.',
                ]);
            }

            $publication = new OrderPublication;
            $publication->forceFill([
                'order_id' => $order->getKey(),
                'service_status' => $order->service_status,
                'public_note' => $note,
                'published_by' => $admin->getKey(),
            ])->save();

            return $publication;
        });
    }
}
