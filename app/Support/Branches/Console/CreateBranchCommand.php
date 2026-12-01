<?php

namespace App\Support\Branches\Console;

use App\Support\Branches\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Provisioning cabang tambahan (keputusan pemilik 1 Des 2026, ADR-001 §8).
 *
 * Cabang selalu dibuat NONAKTIF: PublicBranchContext gagal tertutup bila cabang
 * aktif ≠ 1, dan arah konsultasi publik per cabang (OD-04) belum diputuskan.
 * Aktivasi = keputusan terpisah. Cabang yang sudah ada tidak pernah ditimpa.
 */
class CreateBranchCommand extends Command
{
    protected $signature = 'nayla:branch-create
        {code : Kode cabang, format NSdd (mis. NS02)}
        {name : Nama cabang (mis. "Nayla Service – Cabang Serpong")}';

    protected $description = 'Membuat cabang baru (nonaktif)';

    public function handle(): int
    {
        $code = strtoupper(trim((string) $this->argument('code')));
        $name = trim((string) $this->argument('name'));

        $validator = Validator::make(compact('code', 'name'), [
            'code' => ['required', 'regex:/^NS\d{2}$/', Rule::unique('branches', 'code')],
            'name' => ['required', 'string', 'max:100', Rule::unique('branches', 'name')],
        ], [
            'code.regex' => 'Kode cabang harus format NSdd, mis. NS02.',
            'code.unique' => "Cabang {$code} sudah ada; data cabang tidak ditimpa.",
            'name.unique' => 'Nama cabang sudah dipakai.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        (new Branch)->forceFill(['code' => $code, 'name' => $name, 'is_active' => false])->save();

        $this->info("Cabang {$code} dibuat (nonaktif): {$name}");

        return self::SUCCESS;
    }
}
