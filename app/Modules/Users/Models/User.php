<?php

namespace App\Modules\Users\Models;

use App\Modules\Users\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun login staf (SRS §1.2, §16.3). V1: satu cabang dengan satu akun Admin
 * dan satu akun Teknisi; jumlah akun tidak dibatasi sistem agar siap
 * multi-cabang (docs/architecture/ADR-001-multi-cabang.md).
 * Pelanggan tidak memiliki akun dan tidak disimpan di tabel ini.
 *
 * @property Role $role
 * @property bool $is_active
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Kolom yang boleh diisi massal.
     * role dan is_active sengaja TIDAK termasuk agar tidak bisa diubah lewat input form.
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
        ];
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
