<?php

namespace App\Modules\Consultations\Models;

use App\Modules\Consultations\Enums\ConsultationStatus;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Konsultasi dari form publik (FR-PUB-02..06, §16.8).
 * Dibuat hanya lewat ConsultationSubmissionService; status hanya lewat
 * ConsultationContactService. Path foto tidak ikut serialisasi.
 */
class Consultation extends Model
{
    use BelongsToBranch;

    /** branch_id, code, status, dan kolom foto sengaja tidak fillable. */
    protected $fillable = ['name', 'whatsapp', 'device_model', 'complaint'];

    protected $hidden = ['photo_disk', 'photo_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ConsultationStatus::class,
            'first_contacted_at' => 'datetime',
        ];
    }

    public function hasPhoto(): bool
    {
        return $this->photo_path !== null;
    }

    public function displayWhatsapp(): string
    {
        return WhatsAppNumber::display($this->whatsapp);
    }

    /** Tautan wa.me tanpa tanda + (§16.8). */
    public function whatsappUrl(): string
    {
        return 'https://wa.me/'.ltrim($this->whatsapp, '+');
    }

    /** @return HasMany<ConsultationContactAttempt, $this> */
    public function contactAttempts(): HasMany
    {
        return $this->hasMany(ConsultationContactAttempt::class);
    }

    /** @return BelongsTo<User, $this> */
    public function firstContactor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_contacted_by');
    }
}
