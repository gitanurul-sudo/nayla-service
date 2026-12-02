<?php

namespace App\Modules\Diagnosis\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Isi diagnosis. is_draft = draft kerja bersama (ditimpa); version_number = versi resmi
 * (dikirim / dikoreksi Admin), tidak diubah lagi. estimated_total = satu angka final (OD-13).
 */
class DiagnosisVersion extends Model
{
    public const SOURCE_TECHNICIAN = 'teknisi';

    public const SOURCE_ADMIN = 'admin';

    protected $fillable = ['findings', 'recommendation', 'estimated_total', 'estimated_duration', 'edited_by', 'source'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_draft' => 'boolean', 'estimated_total' => 'integer', 'version_number' => 'integer'];
    }

    /** @return HasMany<DiagnosisPartNeed, $this> */
    public function partNeeds(): HasMany
    {
        return $this->hasMany(DiagnosisPartNeed::class);
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /** Field wajib sebelum dikirim (keputusan 6a). */
    public function isComplete(): bool
    {
        return trim((string) $this->findings) !== ''
            && trim((string) $this->recommendation) !== ''
            && $this->estimated_total !== null
            && trim((string) $this->estimated_duration) !== '';
    }
}
