<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\PublicBranchUnavailable;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Support\Branch\Concerns\UsesBranchScopedTable;
use Tests\Feature\Support\Branch\Fixtures\BranchScopedRecord;
use Tests\TestCase;

/**
 * Penghapusan (dan perubahan) lintas cabang lewat builder, instance model, dan
 * relasi (ADR-001 §4.2, §4.5, §7.4).
 *
 * Laravel menghapus/memperbarui instance model lewat newModelQuery() yang TIDAK
 * memuat global scope (hanya WHERE id = ?). Setiap test memeriksa isi tabel
 * langsung sebelum dan sesudah operasi.
 */
class BranchDeleteIsolationTest extends TestCase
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
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->{$role}()->forBranch($branch)->create());
    }

    private function idOf(string $label): int
    {
        return (int) DB::table(BranchScopedRecord::TABLE)->where('label', $label)->value('id');
    }

    /**
     * Instance NS02 yang dimuat secara sah oleh staf NS02, lalu sesi berganti ke Admin NS01.
     */
    private function loadSecondBranchRecordThenSwitchToNs01(): BranchScopedRecord
    {
        $this->actAsStaffOf($this->second, 'teknisi');
        $record = BranchScopedRecord::query()->findOrFail($this->idOf('ns02-a'));

        $this->actAsStaffOf($this->ns01);

        return $record;
    }

    /** 1 */
    public function test_force_delete_aimed_at_other_branch_data_leaves_it_intact(): void
    {
        $this->actAsStaffOf($this->ns01);
        $before = $this->allRows();

        $deleted = BranchScopedRecord::query()->whereKey($this->idOf('ns02-a'))->forceDelete();
        $deletedByBranch = BranchScopedRecord::query()->where('branch_id', $this->second->id)->forceDelete();

        $this->assertSame(0, $deleted);
        $this->assertSame(0, $deletedByBranch);
        $this->assertSame($before, $this->allRows(), 'Data NS02 (dan NS01) harus utuh.');
    }

    /** 2 */
    public function test_force_delete_of_own_data_succeeds(): void
    {
        $this->actAsStaffOf($this->ns01);
        $this->assertSame(2, $this->rowsOf($this->ns01));
        $this->assertSame(1, $this->rowsOf($this->second));

        $this->assertSame(1, BranchScopedRecord::query()->whereKey($this->idOf('ns01-a'))->forceDelete());
        $this->assertSame(1, BranchScopedRecord::query()->forceDelete());

        $this->assertSame(0, $this->rowsOf($this->ns01));
        $this->assertSame(1, $this->rowsOf($this->second), 'Data NS02 tidak boleh ikut terhapus.');
    }

    /** 3 */
    public function test_preloaded_other_branch_instance_cannot_be_deleted(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $before = $this->allRows();

        foreach ([
            'delete()' => fn () => $record->delete(),
            'forceDelete()' => fn () => $record->forceDelete(),
            'deleteQuietly()' => fn () => $record->deleteQuietly(),
            'withoutEvents delete()' => fn () => BranchScopedRecord::withoutEvents(fn () => $record->delete()),
        ] as $method => $delete) {
            $record->exists = true;
            $delete();

            $this->assertSame($before, $this->allRows(), "{$method} tidak boleh menghapus data NS02.");
        }
    }

    /** 3 (tambahan): instance cabang lain juga tidak boleh diubah. */
    public function test_preloaded_other_branch_instance_cannot_be_updated(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $before = $this->allRows();

        $record->label = 'diubah-ns01';
        $record->save();
        $record->label = 'diubah-diam';
        $record->saveQuietly();
        $record->increment('counter');
        $record->touch();

        $this->assertSame($before, $this->allRows(), 'Instance NS02 tidak boleh diubah dalam konteks Admin NS01.');
    }

    public function test_own_instance_delete_and_update_still_work(): void
    {
        $this->actAsStaffOf($this->ns01);
        $own = BranchScopedRecord::query()->findOrFail($this->idOf('ns01-a'));

        $own->label = 'ns01-diubah';
        $own->save();
        $this->assertSame('ns01-diubah', DB::table(BranchScopedRecord::TABLE)->where('id', $own->id)->value('label'));

        $this->assertTrue($own->delete());
        $this->assertSame(0, DB::table(BranchScopedRecord::TABLE)->where('id', $own->id)->count());
        $this->assertSame(1, $this->rowsOf($this->ns01));
        $this->assertSame(1, $this->rowsOf($this->second));
    }

    /** 4 */
    public function test_delete_through_relation_does_not_bypass_isolation(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $before = $this->allRows();

        // Relasi milik instance NS02 menunjuk data NS02; konteks Admin NS01.
        $this->assertSame(0, $record->siblings()->delete());
        $this->assertSame(0, $record->siblings()->forceDelete());
        $this->assertSame(0, $record->siblings()->getQuery()->count());
        $record->siblings()->getResults()->each->delete();

        $this->assertSame($before, $this->allRows(), 'Relasi tidak boleh menghapus data NS02.');
    }

    public function test_delete_through_relation_of_own_data_works(): void
    {
        $this->actAsStaffOf($this->ns01);
        $own = BranchScopedRecord::query()->findOrFail($this->idOf('ns01-a'));

        $this->assertSame(2, $own->siblings()->delete());

        $this->assertSame(0, $this->rowsOf($this->ns01));
        $this->assertSame(1, $this->rowsOf($this->second));
    }

    public function test_guest_cannot_delete_a_preloaded_staff_instance(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $this->app['auth']->forgetGuards(); // guest; konteks publik = 2 cabang aktif → gagal tertutup
        $before = $this->allRows();

        try {
            $record->delete();
            $this->fail('Guest seharusnya tidak dapat menghapus.');
        } catch (PublicBranchUnavailable $e) {
            $this->assertSame(2, $e->activeBranches);
        }

        $this->assertSame($before, $this->allRows());
    }

    public function test_guest_with_valid_public_context_cannot_delete_other_branch_instance(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $this->second->forceFill(['is_active' => false])->save(); // konteks publik valid = NS01
        $this->app['auth']->forgetGuards();
        $before = $this->allRows();

        $record->delete();

        $this->assertSame($before, $this->allRows(), 'Guest hanya dapat menghapus pada cabang publik (NS01).');
    }

    public function test_staff_without_valid_branch_cannot_delete(): void
    {
        $record = $this->loadSecondBranchRecordThenSwitchToNs01();
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->admin()->withoutBranch()->create());
        $before = $this->allRows();

        $this->expectException(StaffBranchUnavailable::class);

        try {
            $record->delete();
        } finally {
            $this->assertSame($before, $this->allRows());
        }
    }
}
