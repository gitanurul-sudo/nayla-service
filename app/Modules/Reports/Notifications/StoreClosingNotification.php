<?php

namespace App\Modules\Reports\Notifications;

use App\Modules\Payments\Models\Payment;
use App\Modules\Reports\Models\StoreClosing;
use App\Support\Branches\Branch;
use Illuminate\Notifications\Notification;

/**
 * Lonceng Owner (Slice 12C, 6a): toko ditutup / tidak ditutup / ada selisih kas.
 * Hanya angka ringkas & id; tanpa data pelanggan.
 */
class StoreClosingNotification extends Notification
{
    public function __construct(private readonly StoreClosing $closing, private readonly Branch $branch) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $date = $this->closing->business_date->format('d/m/Y');
        $store = preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $this->branch->name) ?: $this->branch->name;
        $difference = (int) $this->closing->difference;

        [$kind, $message] = match (true) {
            ! $this->closing->isClosed() => ['tidak_ditutup', "{$store} tidak ditutup pada {$date}."],
            $difference !== 0 => ['selisih', "{$store} ditutup {$date} · selisih kas ".($difference > 0 ? '+' : '−').Payment::rupiah(abs($difference)).'.'],
            default => ['ditutup', "{$store} ditutup {$date} · kas cocok."],
        };
        if ($this->closing->version > 1) {
            $message .= ' (tutup ulang)';
        }

        return [
            'kind' => $kind,
            'message' => $message,
            'branch_code' => $this->branch->code,
            'date' => $this->closing->business_date->toDateString(),
            'closing_id' => $this->closing->getKey(),
        ];
    }
}
