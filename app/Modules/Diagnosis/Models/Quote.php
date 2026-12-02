<?php

namespace App\Modules\Diagnosis\Models;

use App\Modules\Diagnosis\Enums\QuoteStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu versi penawaran (Slice 3B). Isi tidak pernah diedit; harga berubah → versi baru.
 * Hanya status yang berubah (terkirim → diganti / disetujui / ditolak) lewat QuoteWorkflow.
 * Cabang ikut pesanan; selalu diambil lewat Order yang ter-scope cabang.
 */
class Quote extends Model
{
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'total' => 'integer',
            'version_number' => 'integer',
            'items' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasOne<QuoteDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(QuoteDecision::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function formattedTotal(): string
    {
        return 'Rp '.number_format($this->total, 0, ',', '.');
    }
}
