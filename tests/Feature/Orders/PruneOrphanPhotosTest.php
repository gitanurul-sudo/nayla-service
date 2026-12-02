<?php

namespace Tests\Feature\Orders;

use App\Modules\Orders\Console\PruneOrphanPhotosCommand;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\OrdersServiceProvider;
use App\Modules\Orders\Services\OrderPhotoStorage;
use App\Modules\Users\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Jaring pengaman foto yatim + jadwal (slice 3.2.8): AC-44, T4, spec §4.3.
 */
class PruneOrphanPhotosTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 25 * 3600;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(OrderPhotoStorage::DISK);
    }

    private function file(string $path, int $ageSeconds): string
    {
        $disk = Storage::disk(OrderPhotoStorage::DISK);
        $disk->put($path, 'bytes');
        touch($disk->path($path), time() - $ageSeconds);

        return $path;
    }

    /**
     * @return array{oldOrphan: string, newOrphan: string, known: string, outside: string}
     */
    private function fixtures(): array
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $order = Order::factory()->create();

        $known = $this->file("orders/{$order->id}/terdaftar.jpg", self::OLD);
        $order->photos()->create([
            'stage' => 'penerimaan', 'is_initial' => true, 'disk' => OrderPhotoStorage::DISK,
            'path' => $known, 'mime' => 'image/jpeg', 'size_bytes' => 5, 'uploaded_by' => $admin->id,
        ]);

        return [
            'oldOrphan' => $this->file('orders/999/yatim-lama.jpg', self::OLD),
            'newOrphan' => $this->file('orders/999/yatim-baru.jpg', 3600),
            'known' => $known,
            'outside' => $this->file('lain/berkas.jpg', self::OLD),
        ];
    }

    public function test_dry_run_only_reports(): void
    {
        $files = $this->fixtures();

        $this->artisan('orders:prune-orphan-photos', ['--dry-run' => true])
            ->expectsOutputToContain('Ditemukan 1 file foto yatim (dry-run')
            ->assertSuccessful();

        foreach ($files as $path) {
            Storage::disk(OrderPhotoStorage::DISK)->assertExists($path);
        }
    }

    public function test_deletes_only_orphans_older_than_24_hours_inside_orders(): void
    {
        $files = $this->fixtures();
        Log::spy();

        $this->artisan('orders:prune-orphan-photos')
            ->expectsOutputToContain('1 file foto yatim dihapus.')
            ->assertSuccessful();

        $disk = Storage::disk(OrderPhotoStorage::DISK);
        $disk->assertMissing($files['oldOrphan']);
        $disk->assertExists($files['newOrphan']);
        $disk->assertExists($files['known']);
        $disk->assertExists($files['outside']);

        // Log hanya jumlah, tanpa path.
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $context === ['orphans' => 1, 'dry_run' => false])->once();
    }

    public function test_runs_cleanly_when_directory_is_empty(): void
    {
        $this->artisan('orders:prune-orphan-photos')->expectsOutputToContain('0 file foto yatim dihapus.')->assertSuccessful();
    }

    public function test_is_scheduled_daily_at_03_wib_without_overlap(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, 'orders:prune-orphan-photos'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('0 3 * * *', $event->expression);
        $this->assertSame('03:00', OrdersServiceProvider::PRUNE_PHOTOS_AT);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
        $this->assertSame(24, PruneOrphanPhotosCommand::MIN_AGE_HOURS);
    }
}
