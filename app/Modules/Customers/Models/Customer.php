<?php

namespace App\Modules\Customers\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pelanggan servis (SRS §5.5). Data GLOBAL: tidak memakai BelongsToBranch
 * dan tidak memiliki branch_id. Akses direktori dibatasi untuk Admin di route.
 * Tidak ada penghapusan agar riwayat servis tetap utuh.
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'address'];

    /**
     * Simpan nomor telepon dalam bentuk angka saja (awalan + dipertahankan).
     */
    public static function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return (str_starts_with($phone, '+') ? '+' : '').$digits;
    }

    /**
     * Cari berdasarkan nama atau nomor telepon (nomor dicocokkan per digit).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $keyword) ?? '';

        return $query->where(function (Builder $q) use ($like, $digits) {
            $q->where('name', 'like', $like);

            if ($digits !== '') {
                $q->orWhere('phone', 'like', '%'.$digits.'%');
            }
        });
    }

    public function initials(): string
    {
        $words = array_slice(array_filter(preg_split('/\s+/', trim($this->name)) ?: []), 0, 2);

        return mb_strtoupper(implode('', array_map(fn (string $word) => mb_substr($word, 0, 1), $words)));
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
