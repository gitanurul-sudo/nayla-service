<?php

namespace Tests\Feature\Support\Branch;

use App\Support\Branches\Branch;
use App\Support\Branches\PublicBranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `nayla:branch-create` — cabang tambahan selalu nonaktif (ADR-001 §8).
 */
class BranchProvisioningCommandTest extends TestCase
{
    use RefreshDatabase;

    private const SERPONG = "Nayla Service \u{2013} Cabang Serpong";

    public function test_creates_inactive_branch(): void
    {
        $this->artisan('nayla:branch-create', ['code' => 'ns02', 'name' => self::SERPONG])
            ->expectsOutputToContain('Cabang NS02 dibuat (nonaktif)')
            ->assertSuccessful();

        $branch = Branch::query()->where('code', 'NS02')->firstOrFail();
        $this->assertSame(self::SERPONG, $branch->name);
        $this->assertFalse($branch->is_active);
    }

    public function test_public_context_still_resolves_ns01_after_extra_inactive_branches(): void
    {
        $this->artisan('nayla:branch-create', ['code' => 'NS02', 'name' => self::SERPONG])->assertSuccessful();
        $this->artisan('nayla:branch-create', ['code' => 'NS03', 'name' => "Nayla Service \u{2013} Cabang Cisauk"])->assertSuccessful();

        $this->assertSame('NS01', app(PublicBranchContext::class)->branch()->code);
        $this->assertSame(1, Branch::query()->active()->count());
    }

    public function test_existing_branch_is_never_overwritten(): void
    {
        $this->artisan('nayla:branch-create', ['code' => 'NS01', 'name' => 'Nama Lain'])
            ->expectsOutputToContain('sudah ada')
            ->assertFailed();

        $ns01 = Branch::query()->where('code', 'NS01')->firstOrFail();
        $this->assertSame("Nayla Service \u{2013} Cabang ITC", $ns01->name);
        $this->assertTrue($ns01->is_active);
    }

    public function test_rejects_invalid_code_and_duplicate_name(): void
    {
        $this->artisan('nayla:branch-create', ['code' => 'SERPONG', 'name' => self::SERPONG])
            ->expectsOutputToContain('format NSdd')
            ->assertFailed();

        $this->artisan('nayla:branch-create', ['code' => 'NS02', 'name' => "Nayla Service \u{2013} Cabang ITC"])
            ->expectsOutputToContain('Nama cabang sudah dipakai')
            ->assertFailed();

        $this->assertSame(1, Branch::query()->count());
    }
}
