<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Pembelian sparepart per cabang (§14.4.3 DEC-28, §16.9). Append-only: salah input dikoreksi
 * dengan penyesuaian stok beralasan, bukan mengubah/menghapus pembelian.
 */
class Purchase extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    public const NOTE_MAX = 500;

    protected $fillable = ['supplier_id', 'order_id', 'supplier_invoice', 'purchased_on', 'total', 'note', 'created_by', 'submission_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['purchased_on' => 'date', 'total' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pembelian tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Pembelian tidak boleh dihapus.'));
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Pembelian mendadak untuk satu nota (§16.9, keputusan 5B-3a).
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
