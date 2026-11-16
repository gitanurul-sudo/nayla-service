<?php

namespace App\Modules\Customers\Models;

use App\Modules\Customers\Support\WhatsAppNumber;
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
     * Nomor WhatsApp dalam bentuk tampilan 08… (database menyimpan +62…, keputusan D9).
     */
    public function displayPhone(): string
    {
        return WhatsAppNumber::display((string) $this->phone);
    }

    /**
     * Cari berdasarkan nama atau nomor telepon. Nomor dicocokkan sebagian per digit;
     * awalan 0 (bentuk tampilan 08…) dicocokkan ke bentuk database +62….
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
        $digits = WhatsAppNumber::searchDigits($keyword);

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
