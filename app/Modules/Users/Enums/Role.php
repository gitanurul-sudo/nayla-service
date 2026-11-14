<?php

namespace App\Modules\Users\Enums;

/**
 * Role akun staf V1 (SRS §9.3, §14.2.2, §16.3).
 *
 * Disimpan sebagai string pada users.role sehingga role baru (misalnya Owner)
 * dapat ditambahkan kemudian tanpa mengubah struktur tabel.
 */
enum Role: string
{
    case Admin = 'admin';
    case Teknisi = 'teknisi';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Teknisi => 'Teknisi',
        };
    }
}
