<?php

namespace Tests\Feature\Support\Branch\Fixtures;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model khusus pengujian untuk membuktikan isolasi cabang tanpa membuat modul
 * bisnis. Tabelnya TEMPORARY dan hanya ada selama test di nayla_service_test.
 */
class BranchScopedRecord extends Model
{
    use BelongsToBranch;

    public const TABLE = 'branch_scope_test_records';

    protected $table = self::TABLE;

    /** branch_id sengaja tidak fillable (ADR-001 §4.2). */
    protected $fillable = ['label'];

    /**
     * Local scope bernama mirip method tulis ("update…"/"delete…") — harus tetap
     * dapat dipakai; builder hanya menolak method tulis ke query mentah.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUpdatedLabel(Builder $query, string $label): Builder
    {
        return $query->where('label', $label);
    }

    /**
     * Relasi ke model ber-cabang yang sama, untuk menguji tulis lewat relasi.
     *
     * @return HasMany<self, $this>
     */
    public function siblings(): HasMany
    {
        return $this->hasMany(self::class, 'branch_id', 'branch_id');
    }
}
