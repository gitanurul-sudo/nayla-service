<?php

namespace App\Modules\Users\Console;

use Illuminate\Validation\Rules\Password;

/**
 * Aturan minimum password akun staf.
 * SRS tidak menetapkan panjang password; nilai ini adalah standar teknis
 * yang dapat disesuaikan pemilik proyek.
 */
final class StaffPassword
{
    public const MIN_LENGTH = 12;

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)->letters()->numbers();
    }
}
