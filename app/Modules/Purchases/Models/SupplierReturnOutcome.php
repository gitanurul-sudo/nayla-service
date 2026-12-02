<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Purchases\Enums\ReturnResult;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Jawaban supplier atas sebagian/seluruh retur (§16.9, keputusan 7-2a). Append-only. */
class SupplierReturnOutcome extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $fillable = ['supplier_return_id', 'result', 'quantity', 'amount', 'note', 'resolved_on', 'stock_movement_id', 'created_by', 'submission_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['result' => ReturnResult::class, 'quantity' => 'integer', 'amount' => 'integer', 'resolved_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Hasil retur tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Hasil retur tidak boleh dihapus.'));
    }

    /** @return BelongsTo<SupplierReturn, $this> */
    public function supplierReturn(): BelongsTo
    {
        return $this->belongsTo(SupplierReturn::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
