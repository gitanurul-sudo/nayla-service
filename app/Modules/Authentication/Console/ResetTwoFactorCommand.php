<?php

namespace App\Modules\Authentication\Console;

use App\Modules\Authentication\TwoFactor\TwoFactorAuthenticator;
use App\Modules\Users\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Darurat (Slice 11A): HP & kode cadangan hilang. 2FA dimatikan; saat login berikutnya Owner
 * wajib memasang 2FA lagi.
 */
class ResetTwoFactorCommand extends Command
{
    protected $signature = 'nayla:two-factor-reset {email : Email akun}';

    protected $description = 'Matikan 2FA akun (HP dan kode cadangan hilang); wajib dipasang ulang saat login';

    public function handle(TwoFactorAuthenticator $twoFactor, SecurityAudit $audit): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("Akun {$email} tidak ditemukan.");

            return self::FAILURE;
        }

        if (! $user->hasTwoFactorEnabled()) {
            $this->info('2FA akun ini memang belum aktif.');

            return self::SUCCESS;
        }

        if (! $this->confirm("Matikan 2FA untuk {$user->email}?", false)) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        $twoFactor->reset($user);
        $audit->record('account.two_factor_reset', 'user', (int) $user->id, $user->branch_id, null);

        $this->info('2FA dimatikan. Saat login berikutnya akun wajib memasang 2FA lagi.');

        return self::SUCCESS;
    }
}
