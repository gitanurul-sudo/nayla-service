<?php

namespace App\Modules\Orders\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan teknisi (D5, AR-4). ≤ 1 aktif per pesanan dijaga UNIQUE(active_order_id).
 * Dibuat/diakhiri lewat AssignmentService (3.2.6). Tidak menyimpan prioritas (D13).
 */
class OrderAssignment extends Model
{
    /** active_order_id = kolom generated MySQL; sengaja tidak fillable. */
    protected $fillable = ['technician_id', 'assigned_by', 'note', 'started_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }
}
