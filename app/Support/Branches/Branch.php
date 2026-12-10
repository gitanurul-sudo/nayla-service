<?php

namespace App\Support\Branches;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Cabang (ADR-001 §7, OD-01). V1 hanya memiliki satu cabang aktif: NS01.
 *
 * Tabel dimiliki app/Support. Tidak ada UI pengelolaan cabang; data cabang
 * pertama dibuat oleh migration create_branches_table (OD-34).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property bool $sells_parts  menjual sparepart lepas → pakai harga toko (CR-UJI-9)
 */
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * Tidak ada kolom yang boleh diisi massal: cabang tidak dibuat atau diubah
     * dari input form pada V1.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sells_parts' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Branch>  $query
     * @return Builder<Branch>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    protected static function newFactory(): BranchFactory
    {
        return BranchFactory::new();
    }
}
