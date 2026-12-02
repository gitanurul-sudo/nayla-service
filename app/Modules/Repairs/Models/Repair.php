<?php

namespace App\Modules\Repairs\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Status teknis perbaikan per pesanan (OD-29; FR-TEK-DSH-03/08). Selesai teknis ≠ pesanan selesai.
 * Selalu dibaca lewat Order yang sudah lolos scope cabang / policy.
 */
class Repair extends Model
{
    protected $fillable = ['order_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['technical_done_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technical_done_by');
    }

    public function isDone(): bool
    {
        return $this->technical_done_at !== null;
    }
}
