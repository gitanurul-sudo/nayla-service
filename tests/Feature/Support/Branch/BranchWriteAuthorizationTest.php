<?php

namespace Tests\Feature\Support\Branch;

use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\Exceptions\CrossBranchWriteRejected;
use App\Support\Branches\Exceptions\PublicBranchUnavailable;
use App\Support\Branches\Exceptions\StaffBranchUnavailable;
use App\Support\Branches\Exceptions\SystemBranchUnavailable;
use App\Support\Branches\SystemBranchContext;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Support\Branch\Concerns\UsesBranchScopedTable;
use Tests\Feature\Support\Branch\Fixtures\BranchScopedRecord;
use Tests\TestCase;
use Throwable;

/**
 * Otorisasi tulis model ber-cabang (ADR-001 §4.2, §7.3, §7.4).
 *
 * branch_id hanya sah bila sama dengan cabang dari konteks tepercaya:
 * staf → StaffBranchContext, sistem → SystemBranchContext, publik →
 * PublicBranchContext. Nilai non-null BUKAN bukti otorisasi.
 */
class BranchWriteAuthorizationTest extends TestCase
{
    use RefreshDatabase;
    use UsesBranchScopedTable;

    protected function setUp(): void
    {
        parent::setUp();

        // Default: cabang kedua NONAKTIF sehingga konteks publik = NS01.
        $this->createBranchScopedTable(secondActive: false);
    }

    protected function tearDown(): void
    {
        $this->dropBranchScopedTable();

        parent::tearDown();
    }

    private function system(): SystemBranchContext
    {
        return app(SystemBranchContext::class);
    }

    private function actAsStaffOf(Branch $branch, string $role = 'admin'): void
    {
        $this->actingAs(User::factory()->{$role}()->forBranch($branch)->create());
    }

    /**
     * Menjalankan operasi yang wajib ditolak dan membuktikan tabel tidak berubah.
     *
     * @param  class-string<Throwable>  $expected
     */
    private function assertRejectedWithoutChange(Closure $operation, string $expected): Throwable
    {
        $before = $this->allRows();

        try {
            $operation();
        } catch (Throwable $e) {
            $this->assertInstanceOf($expected, $e, 'Jenis penolakan tidak sesuai: '.$e::class.': '.$e->getMessage());
            $this->assertSame($before, $this->allRows(), 'Data tidak boleh berubah saat operasi ditolak.');

            return $e;
        }

        $this->fail('Operasi seharusnya ditolak.');
    }

    // --- 1–5: proses publik (guest) -------------------------------------------------

    /** 1 */
    public function test_guest_cannot_insert_with_an_arbitrary_branch_id(): void
    {
        foreach ([999999, $this->second->id] as $branchId) {
            $this->assertRejectedWithoutChange(function () use ($branchId) {
                $record = new BranchScopedRecord(['label' => 'publik-palsu']);
                $record->forceFill(['branch_id' => $branchId])->save();
            }, CrossBranchWriteRejected::class);

            $this->assertRejectedWithoutChange(
                fn () => BranchScopedRecord::insert(['branch_id' => $branchId, 'label' => 'publik-palsu']),
                CrossBranchWriteRejected::class,
            );
        }
    }

    /** 2 */
    public function test_guest_cannot_insert_into_an_inactive_branch(): void
    {
        $this->assertFalse($this->second->fresh()->is_active);

        $this->assertRejectedWithoutChange(
            fn () => BranchScopedRecord::insertGetId(['branch_id' => $this->second->id, 'label' => 'nonaktif']),
            CrossBranchWriteRejected::class,
        );
    }

    /** 3 */
    public function test_guest_cannot_insert_when_no_branch_is_active(): void
    {
        $this->ns01->forceFill(['is_active' => false])->save();

        foreach ([null, $this->ns01->id] as $branchId) {
            $error = $this->assertRejectedWithoutChange(function () use ($branchId) {
                $record = new BranchScopedRecord(['label' => 'tanpa-cabang-aktif']);
                $record->forceFill(['branch_id' => $branchId])->save();
            }, PublicBranchUnavailable::class);

            $this->assertSame(0, $error->activeBranches);
        }
    }

    /** 4 */
    public function test_guest_cannot_insert_when_more_than_one_branch_is_active(): void
    {
        $this->second->forceFill(['is_active' => true])->save();

        foreach ([null, $this->ns01->id, $this->second->id] as $branchId) {
            $this->assertRejectedWithoutChange(
                fn () => BranchScopedRecord::insert(['branch_id' => $branchId, 'label' => 'dua-cabang-aktif']),
                PublicBranchUnavailable::class,
            );
        }
    }

    /** 5 */
    public function test_guest_writes_only_with_the_public_context_branch(): void
    {
        $created = BranchScopedRecord::create(['label' => 'publik-otomatis']);
        $this->assertSame($this->ns01->id, (int) $created->fresh()->branch_id);

        $explicit = new BranchScopedRecord(['label' => 'publik-eksplisit']);
        $explicit->forceFill(['branch_id' => $this->ns01->id])->save();
        $this->assertSame($this->ns01->id, (int) $explicit->fresh()->branch_id);

        BranchScopedRecord::insert(['label' => 'publik-massal']);
        $this->assertSame($this->ns01->id, (int) DB::table(BranchScopedRecord::TABLE)->where('label', 'publik-massal')->value('branch_id'));
    }

    public function test_guest_reads_require_explicit_public_scope(): void
    {
        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::count(), StaffBranchUnavailable::class);

        $this->assertSame(['ns01-a', 'ns01-b'], BranchScopedRecord::forPublicBranch()->orderBy('label')->pluck('label')->all());

        $this->second->forceFill(['is_active' => true])->save();
        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::forPublicBranch()->count(), PublicBranchUnavailable::class);
    }

    // --- 6: proses sistem ------------------------------------------------------------

    /** 6 */
    public function test_system_process_writes_only_inside_a_valid_system_context(): void
    {
        $this->second->forceFill(['is_active' => true])->save();

        $created = $this->system()->run($this->second, function () {
            $this->assertSame(['ns02-a'], BranchScopedRecord::query()->pluck('label')->all(), 'Baca dibatasi cabang sistem.');

            $record = BranchScopedRecord::create(['label' => 'sistem']);
            BranchScopedRecord::insert(['branch_id' => $this->second->id, 'label' => 'sistem-massal']);

            $this->assertRejectedWithoutChange(
                fn () => BranchScopedRecord::insert(['branch_id' => $this->ns01->id, 'label' => 'sistem-lintas']),
                CrossBranchWriteRejected::class,
            );

            return $record;
        });

        $this->assertSame($this->second->id, (int) $created->fresh()->branch_id);
        $this->assertSame(3, $this->rowsOf($this->second));
        $this->assertFalse($this->system()->isActive(), 'Konteks sistem harus berakhir setelah run().');
    }

    public function test_system_context_rejects_inactive_or_unsaved_branches(): void
    {
        $this->assertRejectedWithoutChange(
            fn () => $this->system()->run($this->second, fn () => BranchScopedRecord::create(['label' => 'x'])),
            SystemBranchUnavailable::class,
        );

        // Objek Branch yang dibentuk dari input (tidak berasal dari database) tidak dipercaya.
        $forged = (new Branch)->forceFill(['id' => 999999, 'code' => 'NS99', 'is_active' => true]);
        $this->assertRejectedWithoutChange(
            fn () => $this->system()->run($forged, fn () => BranchScopedRecord::create(['label' => 'x'])),
            SystemBranchUnavailable::class,
        );

        $this->assertFalse($this->system()->isActive());
    }

    public function test_system_context_cannot_be_used_inside_an_http_request(): void
    {
        // Simulasi aplikasi yang melayani request HTTP (bukan CLI/queue/scheduler).
        $http = \Mockery::mock(Application::class);
        $http->shouldReceive('runningInConsole')->andReturn(false);
        $context = new SystemBranchContext($http);

        $this->assertRejectedWithoutChange(
            fn () => $context->run($this->ns01, fn () => BranchScopedRecord::create(['label' => 'dari-http'])),
            SystemBranchUnavailable::class,
        );
        $this->assertFalse($context->isActive());
    }

    public function test_system_context_is_restored_after_an_exception(): void
    {
        try {
            $this->system()->run($this->ns01, fn () => throw new LogicException('gagal di tengah proses'));
        } catch (LogicException) {
            // diharapkan
        }

        $this->assertFalse($this->system()->isActive());
    }

    public function test_branch_deactivated_during_system_process_stops_writes(): void
    {
        $this->assertRejectedWithoutChange(function () {
            $this->system()->run($this->ns01, function () {
                $this->ns01->forceFill(['is_active' => false])->save();
                BranchScopedRecord::create(['label' => 'setelah-nonaktif']);
            });
        }, SystemBranchUnavailable::class);
    }

    // --- 7: staf -------------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function staffRoles(): array
    {
        return ['admin' => ['admin'], 'teknisi' => ['teknisi']];
    }

    /** 7 */
    #[DataProvider('staffRoles')]
    public function test_staff_write_only_to_their_own_branch(string $role): void
    {
        $this->actAsStaffOf($this->ns01, $role);

        $this->assertSame($this->ns01->id, (int) BranchScopedRecord::create(['label' => "{$role}-sendiri"])->fresh()->branch_id);

        $this->assertRejectedWithoutChange(function () {
            $record = new BranchScopedRecord(['label' => 'lintas']);
            $record->forceFill(['branch_id' => $this->second->id])->save();
        }, CrossBranchWriteRejected::class);

        $this->assertRejectedWithoutChange(
            fn () => BranchScopedRecord::insertGetId(['branch_id' => $this->second->id, 'label' => 'lintas']),
            CrossBranchWriteRejected::class,
        );
    }

    public function test_staff_cannot_write_through_a_different_system_context(): void
    {
        $this->second->forceFill(['is_active' => true])->save();
        $this->actAsStaffOf($this->ns01);

        $this->assertRejectedWithoutChange(
            fn () => $this->system()->run($this->second, fn () => BranchScopedRecord::create(['label' => 'campur'])),
            CrossBranchWriteRejected::class,
        );
    }

    public function test_staff_without_valid_branch_cannot_write(): void
    {
        $this->actingAs(User::factory()->admin()->withoutBranch()->create());

        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::create(['label' => 'x']), StaffBranchUnavailable::class);
    }

    // --- 8: create() dan save() ---------------------------------------------------

    /** 8 */
    public function test_create_and_save_keep_working_in_every_trusted_context(): void
    {
        $this->actAsStaffOf($this->ns01);
        $record = BranchScopedRecord::create(['label' => 'staf']);
        $record->label = 'staf-diubah';
        $record->save();
        $this->assertSame('staf-diubah', $record->fresh()->label);
        $this->app['auth']->forgetGuards();

        $public = new BranchScopedRecord(['label' => 'publik']);
        $public->save();
        $this->assertSame($this->ns01->id, (int) $public->fresh()->branch_id);

        $system = $this->system()->run($this->ns01, fn () => BranchScopedRecord::create(['label' => 'sistem']));
        $this->assertSame($this->ns01->id, (int) $system->fresh()->branch_id);
    }

    // --- 9: jalur tulis massal / passthrough ----------------------------------------

    /**
     * @return array<string, array{Closure(self): mixed, class-string<Throwable>}>
     */
    public static function bypassAttempts(): array
    {
        $other = fn (self $t) => ['branch_id' => $t->second->id, 'label' => 'bypass'];

        return [
            'insert cabang lain' => [fn (self $t) => BranchScopedRecord::insert([$other($t)]), CrossBranchWriteRejected::class],
            'insertGetId cabang lain' => [fn (self $t) => BranchScopedRecord::insertGetId($other($t)), CrossBranchWriteRejected::class],
            'insertOrIgnore' => [fn (self $t) => BranchScopedRecord::insertOrIgnore([$other($t)]), LogicException::class],
            'upsert' => [fn (self $t) => BranchScopedRecord::upsert([$other($t)], ['id'], ['label']), LogicException::class],
            'insertUsing' => [fn (self $t) => BranchScopedRecord::query()->insertUsing(['branch_id', 'label'], DB::table('branches')->select(['id', 'code'])), LogicException::class],
            'insertOrIgnoreUsing' => [fn (self $t) => BranchScopedRecord::query()->insertOrIgnoreUsing(['branch_id', 'label'], DB::table('branches')->select(['id', 'code'])), LogicException::class],
            'updateOrInsert' => [fn (self $t) => BranchScopedRecord::query()->updateOrInsert(['label' => 'ns02-a'], ['label' => 'ditimpa']), LogicException::class],
            'update branch_id' => [fn (self $t) => BranchScopedRecord::query()->update(['branch_id' => $t->second->id]), LogicException::class],
            'increment + branch_id' => [fn (self $t) => BranchScopedRecord::query()->increment('counter', 1, ['branch_id' => $t->second->id]), LogicException::class],
            'decrement + branch_id' => [fn (self $t) => BranchScopedRecord::query()->decrement('counter', 1, ['branch_id' => $t->second->id]), LogicException::class],
            'incrementEach' => [fn (self $t) => BranchScopedRecord::query()->incrementEach(['counter' => 5]), LogicException::class],
            'decrementEach' => [fn (self $t) => BranchScopedRecord::query()->decrementEach(['counter' => 5]), LogicException::class],
            'updateFrom' => [fn (self $t) => BranchScopedRecord::query()->updateFrom(['label' => 'x']), LogicException::class],
            'truncate' => [fn (self $t) => BranchScopedRecord::query()->truncate(), LogicException::class],
            'truncate statis' => [fn (self $t) => BranchScopedRecord::truncate(), LogicException::class],
        ];
    }

    /** 9 */
    #[DataProvider('bypassAttempts')]
    public function test_mass_and_passthrough_writes_cannot_cross_branches(Closure $attempt, string $expected): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertRejectedWithoutChange(fn () => $attempt($this), $expected);
    }

    public function test_scoped_mass_operations_stay_inside_own_branch(): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertSame(2, BranchScopedRecord::query()->increment('counter', 3));
        $this->assertSame(2, BranchScopedRecord::query()->update(['label' => 'diubah']));
        $this->assertSame(2, BranchScopedRecord::query()->forceDelete());

        $this->assertSame(0, $this->rowsOf($this->ns01));
        $this->assertSame(
            [['label' => 'ns02-a', 'counter' => 0]],
            DB::table(BranchScopedRecord::TABLE)->select(['label', 'counter'])->get()->map(fn ($r) => (array) $r)->all(),
            'Data cabang lain tidak boleh tersentuh.'
        );
    }

    // --- jalur instance model & event dimatikan ------------------------------------

    public function test_writes_with_model_events_disabled_still_cannot_cross_branches(): void
    {
        $this->actAsStaffOf($this->ns01);
        $own = BranchScopedRecord::query()->updatedLabel('ns01-a')->firstOrFail();

        // creating/updating tidak berjalan; builder tetap menjaga.
        $this->assertRejectedWithoutChange(function () {
            $record = new BranchScopedRecord(['label' => 'diam-diam']);
            $record->forceFill(['branch_id' => $this->second->id])->saveQuietly();
        }, CrossBranchWriteRejected::class);

        $this->assertRejectedWithoutChange(
            fn () => BranchScopedRecord::withoutEvents(fn () => $own->forceFill(['branch_id' => $this->second->id])->save()),
            LogicException::class,
        );

        $this->assertRejectedWithoutChange(
            fn () => $own->forceFill(['branch_id' => $this->second->id])->saveQuietly(),
            LogicException::class,
        );
    }

    public function test_model_instance_writes_cannot_cross_branches(): void
    {
        $this->actAsStaffOf($this->ns01);
        $own = BranchScopedRecord::query()->updatedLabel('ns01-a')->firstOrFail();

        $this->assertRejectedWithoutChange(fn () => $own->increment('counter', 1, ['branch_id' => $this->second->id]), LogicException::class);
        $this->assertRejectedWithoutChange(fn () => $own->decrement('counter', 1, ['branch_id' => $this->second->id]), LogicException::class);
        $this->assertRejectedWithoutChange(
            fn () => BranchScopedRecord::forceCreate(['label' => 'paksa', 'branch_id' => $this->second->id]),
            CrossBranchWriteRejected::class,
        );
        $this->assertRejectedWithoutChange(
            fn () => $own->siblings()->insert(['branch_id' => $this->second->id, 'label' => 'relasi']),
            CrossBranchWriteRejected::class,
        );

        $before = $this->allRows();
        $this->assertSame(0, BranchScopedRecord::destroy((int) DB::table(BranchScopedRecord::TABLE)->where('label', 'ns02-a')->value('id')));
        $this->assertSame($before, $this->allRows(), 'destroy() tidak boleh menghapus data cabang lain.');
    }

    public function test_local_scopes_named_like_write_methods_keep_working(): void
    {
        $this->actAsStaffOf($this->ns01);

        $this->assertSame(['ns01-a'], BranchScopedRecord::query()->updatedLabel('ns01-a')->pluck('label')->all());
        $this->assertSame([], BranchScopedRecord::query()->updatedLabel('ns02-a')->pluck('label')->all());
    }

    public function test_guest_mass_update_and_delete_are_rejected_without_explicit_scope(): void
    {
        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::query()->update(['label' => 'x']), StaffBranchUnavailable::class);
        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::query()->delete(), StaffBranchUnavailable::class);
        $this->assertRejectedWithoutChange(fn () => BranchScopedRecord::query()->forceDelete(), StaffBranchUnavailable::class);
    }
}
