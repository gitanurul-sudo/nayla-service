<?php

namespace App\Support\Branches;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Mekanisme isolasi cabang terpusat untuk model bisnis (ADR-001 §4.2, §7.4).
 * Dipakai setiap modul bisnis sejak model pertamanya; tabelnya wajib memiliki
 * kolom branch_id (ADR-001 §7.1). Keputusan cabang selalu dari
 * TrustedBranchResolver (staf → sistem → publik).
 *
 * - Baca: global scope StaffBranchScope membatasi ke cabang staf/sistem.
 *   Data cabang lain tidak ditemukan (mis. mengganti ID di URL → 404).
 *   Proses publik membaca lewat forPublicBranch().
 * - Tulis per model (create/save): branch_id diisi dari konteks tepercaya;
 *   nilai lain ditolak (CrossBranchWriteRejected). Nilai non-null bukan bukti
 *   otorisasi.
 * - Tulis massal dan passthrough ke query mentah dijaga BranchScopedBuilder.
 * - Cabang data yang sudah ada tidak boleh dipindah.
 *
 * Kolom branch_id JANGAN dimasukkan ke $fillable model (dijaga
 * BranchIsolationArchitectureTest).
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new StaffBranchScope);

        static::creating(function (self $model) {
            $model->setAttribute(
                'branch_id',
                app(TrustedBranchResolver::class)->authorizeWrite($model->getAttribute('branch_id')),
            );
        });

        static::updating(function (self $model) {
            if ($model->isDirty('branch_id')) {
                throw new LogicException('Cabang data bisnis tidak boleh dipindahkan.');
            }
        });
    }

    /**
     * Builder yang menutup jalur tulis massal/passthrough lintas cabang.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return BranchScopedBuilder<static>
     */
    public function newEloquentBuilder($query): BranchScopedBuilder
    {
        return new BranchScopedBuilder($query);
    }

    /**
     * Membaca data untuk proses publik Customer (form konsultasi, tracking):
     * menggantikan scope staf dengan satu-satunya cabang aktif dari
     * PublicBranchContext. Tidak menerima cabang sebagai parameter, sehingga
     * input request tidak dapat memilih cabang.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForPublicBranch(Builder $query): Builder
    {
        return $query->withoutGlobalScope(StaffBranchScope::class)
            ->where($this->qualifyColumn('branch_id'), app(TrustedBranchResolver::class)->forPublicRead());
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
