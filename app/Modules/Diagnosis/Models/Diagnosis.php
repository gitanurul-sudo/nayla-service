<?php

namespace App\Modules\Diagnosis\Models;

use App\Modules\Diagnosis\Enums\DiagnosisStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu diagnosis per pesanan (DEC-10, §16.7). Diubah hanya lewat DiagnosisWorkflow.
 * Cabang ikut pesanan: selalu diambil lewat Order yang sudah ter-scope cabang.
 */
class Diagnosis extends Model
{
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DiagnosisStatus::class,
            'lock_version' => 'integer',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<DiagnosisVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DiagnosisVersion::class);
    }

    /** @return HasOne<DiagnosisVersion, $this> */
    public function draft(): HasOne
    {
        return $this->hasOne(DiagnosisVersion::class)->where('is_draft', true);
    }

    /**
     * Versi bernomor terakhir (yang dikirim / dikoreksi Admin).
     *
     * @return HasOne<DiagnosisVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(DiagnosisVersion::class)->where('is_draft', false)->ofMany('version_number', 'max');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
