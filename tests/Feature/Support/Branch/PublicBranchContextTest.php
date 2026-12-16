<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\PublicBranchUnavailable;
use App\Support\Branches\PublicBranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Konteks cabang publik Customer (ADR-001 §7.3 B).
 */
class PublicBranchContextTest extends TestCase
{
    use RefreshDatabase;

    private function ns01(): Branch
    {
        return Branch::query()->where('code', 'NS01')->firstOrFail();
    }

    public function test_uses_the_only_active_branch(): void
    {
        $this->assertSame($this->ns01()->id, app(PublicBranchContext::class)->id());
    }

    public function test_inactive_branches_are_ignored(): void
    {
        Branch::factory()->inactive()->count(2)->create();

        $this->assertSame($this->ns01()->id, app(PublicBranchContext::class)->id());
    }

    public function test_fails_closed_when_no_branch_is_active(): void
    {
        $this->ns01()->forceFill(['is_active' => false])->save();

        $error = $this->expectFailure();

        $this->assertSame(0, $error->activeBranches);
        $this->assertSame(503, $error->getStatusCode());
    }

    public function test_fails_closed_when_more_than_one_branch_is_active(): void
    {
        Branch::factory()->create();

        $error = $this->expectFailure();

        $this->assertSame(2, $error->activeBranches);
    }

    public function test_branch_from_customer_input_is_never_used(): void
    {
        $other = Branch::factory()->inactive()->create();
        $this->registerProbeRoute();

        $this->get("/_uji/konteks-publik?branch_id={$other->id}&branch={$other->code}")
            ->assertOk()
            ->assertExactJson(['branch_id' => $this->ns01()->id]);

        $this->post('/_uji/konteks-publik', ['branch_id' => $other->id, 'branch' => $other->code])
            ->assertOk()
            ->assertExactJson(['branch_id' => $this->ns01()->id]);
    }

    public function test_customer_cannot_pick_a_branch_when_resolution_fails(): void
    {
        $second = Branch::factory()->create();
        $this->registerProbeRoute();

        $response = $this->post('/_uji/konteks-publik', ['branch_id' => $second->id]);

        $response->assertStatus(503);
        $this->assertStringNotContainsString((string) $second->code, $response->getContent());
        $this->assertStringNotContainsString('NS01', $response->getContent());
    }

    public function test_location_section_lists_active_stores_with_their_address(): void
    {
        Branch::query()->where('code', 'NS01')->firstOrFail()->forceFill(['address' => 'Jl. Uji ITC No. 1'])->save();
        Branch::factory()->create(['code' => 'NS03', 'name' => 'Nayla Service – Cabang Cisauk', 'address' => 'Jl. Uji Cisauk No. 3']);
        Branch::factory()->inactive()->create(['code' => 'NS02', 'name' => 'Nayla Service – Cabang Serpong', 'address' => 'Jl. Tutup Serpong']);

        $this->get('/')
            ->assertOk()
            ->assertSee('KUNJUNGI TOKO KAMI')
            ->assertSee('Nayla Service Cisauk')
            ->assertSee('Jl. Uji ITC No. 1')
            ->assertSee('Jl. Uji Cisauk No. 3')
            ->assertDontSee('Jl. Tutup Serpong')
            ->assertDontSee('Nayla Cellular')
            ->assertDontSee('WORKSHOP')
            ->assertDontSee('Nayla Ramadhani');
    }

    public function test_public_context_does_not_depend_on_a_staff_session(): void
    {
        $inactive = Branch::factory()->inactive()->create();
        $this->actingAs(User::factory()->admin()->forBranch($inactive)->create());

        $this->assertSame($this->ns01()->id, app(PublicBranchContext::class)->id());
    }

    private function expectFailure(): PublicBranchUnavailable
    {
        try {
            app(PublicBranchContext::class)->branch();
        } catch (PublicBranchUnavailable $e) {
            return $e;
        }

        $this->fail('PublicBranchContext seharusnya gagal tertutup.');
    }

    private function registerProbeRoute(): void
    {
        // Route publik (tanpa login) seperti form konsultasi/tracking.
        Route::middleware('web')
            ->match(['GET', 'POST'], '/_uji/konteks-publik', fn (PublicBranchContext $context) => ['branch_id' => $context->id()]);
    }
}
