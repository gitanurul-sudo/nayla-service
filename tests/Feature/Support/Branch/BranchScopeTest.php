<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Support\Branch\Concerns\UsesBranchScopedTable;
use Tests\Feature\Support\Branch\Fixtures\BranchScopedRecord;
use Tests\TestCase;

/**
 * Isolasi BACA cabang terpusat (ADR-001 §4.2, §4.5, §7.4).
 * Otorisasi tulis: BranchWriteAuthorizationTest.
 *
 * Cabang kedua dibuat HANYA di database test; data di TEMPORARY TABLE.
 * Tidak ada modul bisnis yang dibuat.
 */
class BranchScopeTest extends TestCase
{
    use RefreshDatabase;
    use UsesBranchScopedTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBranchScopedTable();
    }

    protected function tearDown(): void
    {
        $this->dropBranchScopedTable();

        parent::tearDown();
    }

    private function actAsStaffOf(Branch $branch, string $role = 'admin'): void
    {
        $this->actingAs(User::factory()->{$role}()->forBranch($branch)->create());
    }

    private function secondBranchRecordId(): int
    {
        return (int) DB::table(BranchScopedRecord::TABLE)->where('label', 'ns02-a')->value('id');
    }

    public function test_staff_of_ns01_only_sees_ns01_data(): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertSame(['ns01-a', 'ns01-b'], BranchScopedRecord::query()->orderBy('label')->pluck('label')->all());
        $this->assertSame(2, BranchScopedRecord::count());
    }

    public function test_staff_of_second_branch_only_sees_its_own_data(): void
    {
        $this->actAsStaffOf($this->second, 'teknisi');

        $this->assertSame(['ns02-a'], BranchScopedRecord::query()->pluck('label')->all());
    }

    public function test_other_branch_record_cannot_be_opened_by_id(): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertNull(BranchScopedRecord::find($this->secondBranchRecordId()));

        $this->expectException(ModelNotFoundException::class); // → 404 di HTTP
        BranchScopedRecord::findOrFail($this->secondBranchRecordId());
    }

    public function test_explicit_filter_cannot_widen_the_scope(): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertSame(0, BranchScopedRecord::where('branch_id', $this->second->id)->count());
        // orWhere dibungkus terpisah dari scope cabang oleh Eloquent: (… OR …) AND branch_id = NS01.
        $this->assertSame(
            ['ns01-a'],
            BranchScopedRecord::where('label', 'ns01-a')->orWhere('label', 'ns02-a')->pluck('label')->all(),
        );
    }

    public function test_new_data_ignores_branch_id_from_form_input(): void
    {
        $this->actAsStaffOf($this->ns01);

        // branch_id tidak fillable: input diabaikan, cabang dari konteks staf.
        $record = BranchScopedRecord::create(['label' => 'baru', 'branch_id' => $this->second->id]);

        $this->assertSame($this->ns01->id, (int) $record->fresh()->branch_id);
    }

    public function test_branch_of_existing_data_cannot_be_moved(): void
    {
        $this->actAsStaffOf($this->ns01);
        $record = BranchScopedRecord::query()->where('label', 'ns01-a')->firstOrFail();

        $this->expectException(LogicException::class);
        $record->forceFill(['branch_id' => $this->second->id])->save();
    }

    public function test_query_without_staff_session_fails_closed(): void
    {
        try {
            BranchScopedRecord::count();
            $this->fail('Query tanpa konteks staf seharusnya gagal, bukan mengembalikan semua cabang.');
        } catch (StaffBranchUnavailable $e) {
            $this->assertSame(StaffBranchUnavailable::NOT_AUTHENTICATED, $e->reason);
        }
    }

    public function test_query_by_staff_without_valid_branch_fails_closed(): void
    {
        $this->actingAs(User::factory()->admin()->withoutBranch()->create());

        try {
            BranchScopedRecord::count();
            $this->fail('Staf tanpa cabang seharusnya tidak dapat membaca data.');
        } catch (StaffBranchUnavailable $e) {
            $this->assertSame(StaffBranchUnavailable::MISSING_BRANCH, $e->reason);
        }
    }

    public function test_public_read_uses_only_the_public_context_branch(): void
    {
        $this->second->forceFill(['is_active' => false])->save();

        $this->assertSame(['ns01-a', 'ns01-b'], BranchScopedRecord::forPublicBranch()->orderBy('label')->pluck('label')->all());
    }

    public function test_branch_relation(): void
    {
        $this->actAsStaffOf($this->second);

        $this->assertSame('NS02', BranchScopedRecord::firstOrFail()->branch->code);
    }
}
