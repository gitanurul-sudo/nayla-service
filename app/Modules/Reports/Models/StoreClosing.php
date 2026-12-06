<?php

namespace App\Modules\Reports\Models;

use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tutup toko harian per cabang (Slice 12C). Append-only: tutup ulang = versi baru.
 *
 * @property int $id
 * @property int $branch_id
 * @property \Illuminate\Support\Carbon $business_date
 * @property int $version
 * @property string $status
 * @property ?int $drawer_total
 * @property ?int $opening_float
 * @property int $expected_cash
 * @property ?int $difference
 * @property ?string $note
 * @property ?string $reason
 * @property array<string, mixed> $summary
 * @property ?int $closed_by
 * @property \Illuminate\Support\Carbon $closed_at
 */
class StoreClosing extends Model
{
    use BelongsToBranch;

    public const CLOSED = 'ditutup';

    public const NOT_CLOSED = 'tidak_ditutup';

    protected $fillable = [
        'business_date', 'version', 'status', 'drawer_total', 'opening_float', 'expected_cash',
        'difference', 'note', 'reason', 'summary', 'closed_by', 'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'version' => 'integer',
            'drawer_total' => 'integer',
            'opening_float' => 'integer',
            'expected_cash' => 'integer',
            'difference' => 'integer',
            'summary' => 'array',
            'closed_at' => 'datetime',
        ];
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    /** Uang tunai hasil hari ini menurut hitungan laci (keputusan 2b). */
    public function countedCash(): ?int
    {
        return $this->drawer_total === null ? null : $this->drawer_total - (int) $this->opening_float;
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
