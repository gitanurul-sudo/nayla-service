<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Models\Concerns\AppendOnly;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Koreksi data penerimaan (G12), satu baris per field, append-only.
 * Nilai akses perangkat tidak pernah dicatat di sini.
 */
class OrderCorrection extends Model
{
    use AppendOnly;

    protected $fillable = ['field', 'old_value', 'new_value', 'reason', 'corrected_by'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
