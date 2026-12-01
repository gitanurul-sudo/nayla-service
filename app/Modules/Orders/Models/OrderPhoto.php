<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Models\Concerns\AppendOnly;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto pesanan di disk privat (D2, G14). Tanpa update/delete: foto awal
 * (is_initial) tidak boleh dihapus atau diganti.
 */
class OrderPhoto extends Model
{
    use AppendOnly;

    protected $fillable = ['stage', 'is_initial', 'disk', 'path', 'mime', 'size_bytes', 'uploaded_by'];

    /** Path internal disk privat tidak ikut serialisasi. */
    protected $hidden = ['disk', 'path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => PhotoStage::class,
            'is_initial' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
