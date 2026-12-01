<?php

namespace App\Modules\Orders\Models;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Urutan nomor nota per cabang per periode (D1, G13, T1). Hanya diakses
 * OrderNumberGenerator di dalam transaksi dengan lockForUpdate.
 *
 * @property int $last_number
 * @property string $period
 */
class OrderNumberSequence extends Model
{
    use BelongsToBranch;

    protected $fillable = ['period'];

    protected $attributes = [
        'last_number' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
