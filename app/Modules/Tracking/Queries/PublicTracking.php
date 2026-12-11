<?php

namespace App\Modules\Tracking\Queries;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Diagnosis\Models\Quote;
use App\Modules\Orders\Models\Order;
use App\Modules\Tracking\Models\OrderPublication;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;

/**
 * Pencarian & data halaman cek status publik (Slice 4; FR-PUB-07..09; keputusan 1a, 3a, 5a).
 *
 * - Verifikasi: nomor nota + 4 digit terakhir nomor WA pelanggan (1a, CR atas FR-PUB-07, OD-32).
 * - Cabang diambil dari KODE di nomor nota (NS01-2612-0001 → NS01) dan wajib aktif; query pesanan
 *   dibatasi branch_id cabang itu secara eksplisit. Terdaftar di BYPASS_EXCEPTIONS.
 * - Data minimal (3a): status & update yang dipublikasikan, merek/model, total penawaran terakhir,
 *   nama + alamat toko. TANPA nama lengkap, WA, foto, PIN/pola, nama teknisi, status internal.
 * Tidak di-cache: status berubah dan data per pesanan.
 */
final class PublicTracking
{
    private const NUMBER_PATTERN = '/^(NS\d{2})-\d{4}-\d{4,}$/';

    public static function normalizeNumber(string $input): string
    {
        return strtoupper(preg_replace('/\s+/', '', $input) ?? '');
    }

    /** Id pesanan bila nomor nota + 4 digit WA cocok; null bila tidak (pesan gagal selalu sama). */
    public function verify(string $orderNumber, string $phoneLast4): ?int
    {
        $number = self::normalizeNumber($orderNumber);

        if (preg_match(self::NUMBER_PATTERN, $number, $m) !== 1 || preg_match('/^\d{4}$/', $phoneLast4) !== 1) {
            return null;
        }

        $branchId = Branch::query()->active()->where('code', $m[1])->value('id');
        if ($branchId === null) {
            return null;
        }

        $order = Order::query()
            ->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $branchId)
            ->where('order_number', $number)
            ->with('customer:id,phone')
            ->first(['id', 'branch_id', 'customer_id', 'order_number']);

        $phone = preg_replace('/\D+/', '', (string) $order?->customer?->phone) ?? '';

        if ($order === null || strlen($phone) < 4 || ! hash_equals(substr($phone, -4), $phoneLast4)) {
            return null;
        }

        return (int) $order->getKey();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function page(int $orderId): ?array
    {
        $order = Order::query()
            ->withoutGlobalScope(StaffBranchScope::class)
            ->whereKey($orderId)
            ->whereIn('branch_id', Branch::query()->active()->select('id'))
            ->first(['id', 'branch_id', 'customer_id', 'order_number', 'device_brand', 'device_model', 'service_status', 'cancellation_fee', 'created_at']);

        if ($order === null) {
            return null;
        }

        $branch = Branch::query()->whereKey($order->branch_id)->first(['id', 'name', 'address']);

        $publications = OrderPublication::query()
            ->where('order_id', $order->getKey())
            ->orderBy('id')
            ->get(['id', 'service_status', 'public_note', 'created_at']);

        // Penawaran yang berlaku: yang menunggu jawaban, lalu yang disetujui; revisi yang ditolak
        // tidak menggeser total yang sudah disetujui (Slice 5B, 2a).
        $quotes = Quote::query()
            ->where('order_id', $order->getKey())
            ->where('status', '!=', QuoteStatus::Diganti->value)
            ->orderByDesc('version_number')
            ->get(['id', 'total', 'duration', 'status']);
        $quote = $quotes->firstWhere('status', QuoteStatus::Terkirim)
            ?? $quotes->firstWhere('status', QuoteStatus::Disetujui)
            ?? $quotes->first();

        return [
            'orderNumber' => $order->order_number,
            'device' => trim($order->device_brand.' '.$order->device_model),
            // CR-UJI-26: nama pelanggan (hanya setelah nota + 4 digit WA cocok); nomor HP tetap tidak ditampilkan.
            'customerName' => $order->customer()->value('name'),
            'receivedAt' => $order->created_at,
            'branchName' => $branch?->name,
            'branchAddress' => $branch?->address,
            'publications' => $publications,
            'current' => $publications->last(),
            'quote' => $quote,
            // Slice 6 (5a): ringkasan bayar diisi modul Payments lewat view composer.
            'trackingOrder' => $order,
        ];
    }
}
