<?php

namespace App\Modules\Users\Models;

use App\Modules\Users\Enums\Role;
use App\Support\Branches\Branch;
use App\Support\Branches\Contracts\HasStaffBranch;
use App\Support\Branches\Contracts\OverseesAllBranches;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun login staf (SRS §1.2, §16.3). V1: satu cabang dengan satu akun Admin
 * dan satu akun Teknisi; jumlah akun tidak dibatasi sistem agar siap
 * multi-cabang (docs/architecture/ADR-001-multi-cabang.md).
 * Pelanggan tidak memiliki akun dan tidak disimpan di tabel ini.
 *
 * Akun Admin/Teknisi wajib terhubung ke cabang aktif melalui branch_id
 * (ADR-001 §7.3 A). Kolom nullable di database hanya untuk Owner kelak.
 *
 * @property Role $role
 * @property bool $is_active
 * @property int|null $branch_id
 */
class User extends Authenticatable implements HasStaffBranch, OverseesAllBranches
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Kolom yang boleh diisi massal.
     * role, is_active, dan branch_id sengaja TIDAK termasuk agar tidak bisa diubah
     * lewat input form (cabang tidak pernah diambil dari input — ADR-001 §4.2).
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'branch_id' => 'integer',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Slice 10: Owner melihat semua cabang (baca saja). */
    public function overseesAllBranches(): bool
    {
        return $this->role === Role::Owner;
    }

    public function staffBranchId(): ?int
    {
        $branchId = $this->getAttribute('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }

    /** Slice 11A (keputusan 2a): hanya Owner yang wajib 2FA. */
    public function requiresTwoFactor(): bool
    {
        return $this->role === Role::Owner;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Inisial nama akun untuk avatar di tampilan staf (maks. 2 huruf).
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $initials = implode('', array_map(
            fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)),
            array_slice($words, 0, 2),
        ));

        return $initials !== '' ? $initials : '?';
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
