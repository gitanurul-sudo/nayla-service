<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Concerns\AppendOnly;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat status pesanan, append-only (§9.1). Diakses hanya lewat Order ter-scope. */
class OrderStatusHistory extends Model
{
    use AppendOnly;

    protected $fillable = ['from_status', 'to_status', 'changed_by', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => ServiceStatus::class,
            'to_status' => ServiceStatus::class,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
