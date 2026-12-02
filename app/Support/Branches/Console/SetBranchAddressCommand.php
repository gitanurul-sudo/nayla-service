<?php

namespace App\Support\Branches\Console;

use App\Support\Branches\Branch;
use Illuminate\Console\Command;

/**
 * Mengisi alamat toko yang tampil di halaman cek status pelanggan (Slice 4, keputusan 5a).
 * Hanya alamat; kode, nama, dan status aktif cabang tidak diubah di sini.
 */
class SetBranchAddressCommand extends Command
{
    protected $signature = 'nayla:branch-address
        {code : Kode cabang (mis. NS01)}
        {address : Alamat toko (maks 255 karakter)}';

    protected $description = 'Mengisi alamat toko untuk halaman cek status pelanggan';

    public function handle(): int
    {
        $code = strtoupper(trim((string) $this->argument('code')));
        $address = preg_replace('/\s+/u', ' ', trim((string) $this->argument('address'))) ?? '';

        if ($address === '' || mb_strlen($address) > 255) {
            $this->error('Alamat wajib diisi, maksimal 255 karakter.');

            return self::FAILURE;
        }

        $branch = Branch::query()->where('code', $code)->first();

        if ($branch === null) {
            $this->error("Cabang {$code} tidak ditemukan.");

            return self::FAILURE;
        }

        $branch->forceFill(['address' => $address])->save();
        $this->info("Alamat {$code} disimpan.");

        return self::SUCCESS;
    }
}
