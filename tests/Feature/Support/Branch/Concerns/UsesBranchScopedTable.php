<?php

namespace Tests\Feature\Support\Branch\Concerns;

use App\Support\Branches\Branch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Support\Branch\Fixtures\BranchScopedRecord;

/**
 * Tabel TEMPORARY untuk model uji ber-cabang, berisi data NS01 dan cabang kedua.
 *
 * CREATE/DROP TEMPORARY TABLE tidak menyebabkan implicit commit, sehingga
 * transaksi RefreshDatabase tetap utuh — SELAMA tidak ada ALTER TABLE / CREATE INDEX
 * (keduanya commit, bahkan untuk temporary table). Temporary table bertahan di koneksi
 * antar-test, jadi selalu dihapus di awal dan akhir test.
 */
trait UsesBranchScopedTable
{
    protected Branch $ns01;

    protected Branch $second;

    protected function createBranchScopedTable(bool $secondActive = true): void
    {
        $this->dropBranchScopedTable();

        Schema::create(BranchScopedRecord::TABLE, function (Blueprint $table) {
            $table->temporary();
            $table->id();
            // Sengaja TANPA ->index(): Laravel membuatnya sebagai ALTER TABLE terpisah, dan di MySQL
            // ALTER TABLE (juga pada temporary table) melakukan implicit commit. Transaksi
            // RefreshDatabase jadi putus → setiap test berikutnya menjalankan migrate:fresh (~9 detik).
            $table->unsignedBigInteger('branch_id');
            $table->string('label');
            $table->unsignedInteger('counter')->default(0);
            $table->timestamps();
        });

        $this->ns01 = Branch::query()->where('code', 'NS01')->firstOrFail();
        $this->second = Branch::factory()->create([
            'code' => 'NS02',
            'name' => 'Cabang Uji Kedua',
            'is_active' => $secondActive,
        ]);

        DB::table(BranchScopedRecord::TABLE)->insert([
            ['branch_id' => $this->ns01->id, 'label' => 'ns01-a'],
            ['branch_id' => $this->ns01->id, 'label' => 'ns01-b'],
            ['branch_id' => $this->second->id, 'label' => 'ns02-a'],
        ]);
    }

    protected function dropBranchScopedTable(): void
    {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS '.BranchScopedRecord::TABLE);
    }

    /**
     * Seluruh baris, langsung dari tabel (melewati scope) untuk pembuktian.
     *
     * @return list<array<string, mixed>>
     */
    protected function allRows(): array
    {
        return DB::table(BranchScopedRecord::TABLE)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    protected function rowsOf(Branch $branch): int
    {
        return DB::table(BranchScopedRecord::TABLE)->where('branch_id', $branch->id)->count();
    }
}
