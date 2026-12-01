<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Models\Concerns\AppendOnly;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histori perubahan prioritas (PRIO-1), append-only. */
class OrderPriorityChange extends Model
{
    use AppendOnly;

    protected $fillable = ['from_priority', 'to_priority', 'changed_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_priority' => Priority::class,
            'to_priority' => Priority::class,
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
