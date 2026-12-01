<?php

namespace App\Modules\Orders\Console;

use App\Modules\Orders\Services\DeviceAccessVault;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;

/**
 * Membuat DEVICE_SECRET_KEY baru (TS-2-B). Hanya mencetak; tidak menulis .env.
 * Mengganti kunci yang sudah dipakai = nilai akses aktif tidak terbaca.
 */
class GenerateDeviceKeyCommand extends Command
{
    protected $signature = 'nayla:device-key';

    protected $description = 'Membuat kunci DEVICE_SECRET_KEY (salin ke .env, simpan di luar backup database)';

    public function handle(): int
    {
        $key = 'base64:'.base64_encode(Encrypter::generateKey(DeviceAccessVault::CIPHER));

        $this->line($key);
        $this->warn('Simpan di .env sebagai DEVICE_SECRET_KEY. Jangan ganti kunci yang sudah dipakai.');

        return self::SUCCESS;
    }
}
