<?php

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentType;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Ledger kas pesanan per cabang (§9.2; AT-14). Append-only: salah catat dikoreksi dengan refund
 * beralasan, bukan mengubah/menghapus baris.
 */
class Payment extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    public const NOTE_MAX = 500;

    protected $fillable = ['order_id', 'type', 'method', 'amount', 'paid_at', 'note', 'recorded_by', 'submission_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Transaksi pembayaran tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Transaksi pembayaran tidak boleh dihapus.'));
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
