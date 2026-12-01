<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Queries\ActiveServiceCategories;
use Database\Factories\ServiceCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Kategori layanan (SRS §14.4.1, DEC-25; keputusan D6/D7/D12).
 *
 * Data GLOBAL: tidak memakai BelongsToBranch dan tidak memiliki branch_id (AR-3).
 * Kategori pada pesanan opsional; katalog boleh kosong. Tidak ada penghapusan:
 * kategori dinonaktifkan agar pesanan lama tetap dapat menampilkannya.
 */
class ServiceCategory extends Model
{
    /** @use HasFactory<ServiceCategoryFactory> */
    use HasFactory;

    /** Status aktif hanya diubah lewat activate()/deactivate(), bukan isian massal. */
    protected $fillable = ['name'];

    /** Kategori baru aktif secara default. */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function activate(): void
    {
        $this->forceFill(['is_active' => true])->save();
    }

    public function deactivate(): void
    {
        $this->forceFill(['is_active' => false])->save();
    }

    /** Daftar kategori aktif di-cache; hapus cache setiap ada perubahan. */
    protected static function booted(): void
    {
        static::saved(fn () => ActiveServiceCategories::forget());
    }

    protected static function newFactory(): ServiceCategoryFactory
    {
        return ServiceCategoryFactory::new();
    }
}
