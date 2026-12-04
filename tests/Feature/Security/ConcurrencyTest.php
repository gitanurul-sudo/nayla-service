<?php

namespace Tests\Feature\Security;

use App\Modules\Diagnosis\Services\DiagnosisWorkflow;
use App\Modules\Diagnosis\Services\QuoteWorkflow;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Services\StockMovementService;
use App\Modules\Inventory\Services\StockTransferService;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderNumberSequence;
use App\Modules\Orders\Services\AssignmentService;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Payments\Models\Payment;
use App\Modules\Repairs\Services\RepairWorkflow;
use App\Modules\Users\Models\User;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CommitsToTestDatabase;
use Tests\TestCase;

/**
 * Slice 11B (keputusan 2a) — uji transaksi bersamaan SUNGGUHAN: dua proses PHP terpisah mulai di
 * saat yang sama dan berebut data yang sama. Data harus ter-commit agar terlihat proses lain, jadi
 * test ini TIDAK memakai RefreshDatabase (lihat CommitsToTestDatabase).
 */
class ConcurrencyTest extends TestCase
{
    use CommitsToTestDatabase;

    private const WORKERS = 2;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCommittedDatabase();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_order_numbers_stay_unique_under_parallel_intake(): void
    {
        $results = $this->runParallel(['scenario' => 'order_number', 'count' => 15, 'user_id' => $this->admin->id]);

        $numbers = array_merge(...array_column($results, 'ok'));
        $this->assertCount(30, $numbers);
        $this->assertCount(30, array_unique($numbers), 'Nomor nota dobel saat simpan bersamaan.');
        $this->assertSame(30, (int) OrderNumberSequence::query()->value('last_number'));
    }

    public function test_last_stock_unit_is_used_only_once(): void
    {
        $part = $this->sparePart();
        DB::transaction(fn () => app(StockMovementService::class)->recordPurchase($part, 1, 100000, $this->admin, (string) Str::uuid()));

        $results = $this->runParallel(['scenario' => 'last_stock_unit', 'part_id' => $part->id, 'user_id' => $this->admin->id]);

        $this->assertSame(1, $this->countOk($results), 'Stok terakhir terpakai lebih dari sekali.');
        $this->assertSame(1, $this->countRejected($results));
        $this->assertSame(0, StockBalance::query()->where('spare_part_id', $part->id)->value('available'));
    }

    public function test_first_stock_movements_of_a_part_do_not_deadlock(): void
    {
        $part = $this->sparePart();

        $results = $this->runParallel(['scenario' => 'first_stock_purchase', 'part_id' => $part->id, 'user_id' => $this->admin->id]);

        $this->assertSame(2, $this->countOk($results));
        $this->assertSame(4, StockBalance::query()->where('spare_part_id', $part->id)->value('available'));
    }

    public function test_parallel_full_payments_cannot_overpay(): void
    {
        $order = $this->readyOrder();

        $results = $this->runParallel(['scenario' => 'payment', 'order_id' => $order->id, 'amount' => 850000, 'user_id' => $this->admin->id]);

        $this->assertSame(1, $this->countOk($results), 'Pembayaran ganda melebihi tagihan.');
        $this->assertSame(1, $this->countRejected($results));
        $this->assertSame(850000, (int) Payment::query()->where('order_id', $order->id)->sum('amount'));
    }

    public function test_transfer_is_received_only_once(): void
    {
        $serpong = Branch::factory()->create(['code' => 'NS02', 'name' => 'Nayla Serpong']);
        $receiver = User::factory()->admin()->forBranch($serpong)->create();
        $part = $this->sparePart();
        DB::transaction(fn () => app(StockMovementService::class)->recordPurchase($part, 3, 100000, $this->admin, (string) Str::uuid()));
        $transfer = app(StockTransferService::class)->send(
            [['to_branch_id' => $serpong->id, 'spare_part_id' => $part->id, 'quantity' => 2]], null, $this->admin, (string) Str::uuid()
        )->sole();

        $results = $this->runParallel(['scenario' => 'transfer_receive', 'transfer_id' => $transfer->id, 'user_id' => $receiver->id]);

        $this->assertSame(1, $this->countOk($results), 'Transfer diterima dua kali.');
        $this->assertSame(1, $this->countRejected($results));
        $this->assertSame(2, StockBalance::query()->withoutGlobalScope(StaffBranchScope::class)
            ->where('branch_id', $serpong->id)->where('spare_part_id', $part->id)->value('available'));
    }

    /**
     * Jalankan WORKERS proses yang mulai serempak; gagal bila ada proses error.
     *
     * @param  array<string, mixed>  $job
     * @return list<array{ok: list<mixed>, rejected: list<string>, error: ?string}>
     */
    private function runParallel(array $job): array
    {
        $job['start_at'] = microtime(true) + 4.0; // waktu boot proses PHP
        $payload = base64_encode(json_encode($job, JSON_THROW_ON_ERROR));
        $connection = config('database.connections.'.config('database.default'));
        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => config('database.default'),
            'DB_HOST' => (string) $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ];

        $processes = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $process = new Process([PHP_BINARY, base_path('tests/Concurrency/worker.php'), $payload], base_path(), $env, null, 180); // longgar: suite penuh bisa lambat
            $process->start();
            $processes[] = $process;
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), 'Worker gagal: '.$process->getErrorOutput().$process->getOutput());
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertNull($result['error'], 'Worker error: '.$result['error']);
            $results[] = $result;
        }

        return $results;
    }

    /** @param list<array{ok: list<mixed>}> $results */
    private function countOk(array $results): int
    {
        return array_sum(array_map(fn (array $r) => count($r['ok']), $results));
    }

    /** @param list<array{rejected: list<string>}> $results */
    private function countRejected(array $results): int
    {
        return array_sum(array_map(fn (array $r) => count($r['rejected']), $results));
    }

    private function sparePart(): SparePart
    {
        return SparePart::query()->create([
            'spare_part_category_id' => SparePartCategory::query()->value('id'),
            'name' => 'LCD Uji Bersamaan', 'min_stock' => 0, 'is_active' => true,
        ]);
    }

    /** Pesanan Siap Diambil dengan tagihan 850.000 (alur sama dengan PaymentFlowTest). */
    private function readyOrder(): Order
    {
        $technician = User::factory()->teknisi()->create();
        $order = Order::factory()->create(['order_number' => 'NS01-2612-0001']);
        app(AssignmentService::class)->assign($order, $technician, $this->admin);
        $order = app(StatusTransitionService::class)->transition($order->fresh(), ServiceStatus::DalamPemeriksaan, $this->admin);

        $workflow = app(DiagnosisWorkflow::class);
        $diagnosis = $workflow->start($order, $technician);
        $diagnosis = $workflow->submit($order, ['findings' => 'LCD retak', 'recommendation' => 'Ganti', 'estimated_total' => 850000, 'estimated_duration' => '2 jam'], $diagnosis->lock_version, $technician);
        $workflow->approve($order, $diagnosis->lock_version, $this->admin);

        $quotes = app(QuoteWorkflow::class);
        $quote = $quotes->send($order->fresh(), 850000, '2 jam', null, (string) Str::uuid(), $this->admin);
        $quotes->decide($order->fresh(), $quote, 'setuju', null, $this->admin);

        app(RepairWorkflow::class)->complete($order->fresh(), null, $technician);
        app(RepairWorkflow::class)->markReady($order->fresh(), $this->admin);

        return $order->fresh();
    }
}
