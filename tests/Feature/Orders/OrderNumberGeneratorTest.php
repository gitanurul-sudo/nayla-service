<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Models\OrderNumberSequence;
use App\Modules\Orders\Services\OrderNumberGenerator;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Nomor nota (D1, G2, G13; AC-01, AC-02, AC-54).
 */
class OrderNumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function actAsAdminOf(?Branch $branch = null): void
    {
        $factory = User::factory()->admin();
        $this->actingAs(($branch ? $factory->forBranch($branch) : $factory)->create());
    }

    private function generate(?Carbon $at = null): string
    {
        return DB::transaction(fn () => app(OrderNumberGenerator::class)->next($at));
    }

    public function test_format_is_branch_code_period_and_four_digits(): void
    {
        $this->actAsAdminOf();

        $this->assertSame('NS01-2612-0001', $this->generate(Carbon::parse('2026-12-05 03:00', 'UTC')));
        $this->assertSame('NS01-2612-0002', $this->generate(Carbon::parse('2026-12-05 04:00', 'UTC')));
    }

    public function test_period_uses_asia_jakarta_not_utc(): void
    {
        $this->actAsAdminOf();

        // 30 Nov 17:30 UTC = 1 Des 00:30 WIB → periode Desember (G2).
        $this->assertSame('NS01-2612-0001', $this->generate(Carbon::parse('2026-11-30 17:30', 'UTC')));
        // 30 Nov 16:59 UTC = 30 Nov 23:59 WIB → masih November.
        $this->assertSame('NS01-2611-0001', $this->generate(Carbon::parse('2026-11-30 16:59', 'UTC')));
        $this->assertSame('UTC', config('app.timezone'));
    }

    public function test_sequence_resets_every_month(): void
    {
        $this->actAsAdminOf();

        $this->generate(Carbon::parse('2026-11-10', 'Asia/Jakarta'));
        $this->generate(Carbon::parse('2026-11-11', 'Asia/Jakarta'));

        $this->assertSame('NS01-2612-0001', $this->generate(Carbon::parse('2026-12-02', 'Asia/Jakarta')));
    }

    public function test_second_branch_has_its_own_sequence(): void
    {
        $at = Carbon::parse('2026-12-02', 'Asia/Jakarta');
        $this->actAsAdminOf();
        $this->generate($at);
        $this->generate($at);

        $second = Branch::factory()->create(['code' => 'NS02']);
        $this->actAsAdminOf($second);

        $this->assertSame('NS02-2612-0001', $this->generate($at));
        $this->assertSame(2, OrderNumberSequence::withoutGlobalScopes()->count());
    }

    public function test_number_grows_past_9999_and_is_never_reused(): void
    {
        $this->actAsAdminOf();
        $at = Carbon::parse('2026-12-02', 'Asia/Jakarta');
        $this->generate($at);
        OrderNumberSequence::query()->where('period', '2612')->firstOrFail()->forceFill(['last_number' => 9999])->save();

        $this->assertSame('NS01-2612-10000', $this->generate($at));
        $this->assertSame('NS01-2612-10001', $this->generate($at));
    }

    public function test_refuses_to_run_outside_a_transaction(): void
    {
        // RefreshDatabase membungkus test dalam transaksi; keluar dulu agar level 0.
        // Belum ada data ditulis di test ini, jadi commit tidak meninggalkan sisa.
        $level = DB::transactionLevel();
        for ($i = 0; $i < $level; $i++) {
            DB::commit();
        }

        try {
            $this->expectException(LogicException::class);
            app(OrderNumberGenerator::class)->next();
        } finally {
            for ($i = 0; $i < $level; $i++) {
                DB::beginTransaction();
            }
        }
    }

    public function test_sequence_row_is_locked_for_update(): void
    {
        $this->actAsAdminOf();
        DB::enableQueryLog();

        $this->generate(Carbon::parse('2026-12-02', 'Asia/Jakarta'));
        $this->generate(Carbon::parse('2026-12-02', 'Asia/Jakarta'));

        $locked = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn ($sql) => str_contains($sql, 'order_number_sequences') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($locked, 'Baris urutan wajib dikunci lockForUpdate (AC-01).');
    }
}
