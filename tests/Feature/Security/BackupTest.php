<?php

namespace Tests\Feature\Security;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Backup\OffsiteBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CommitsToTestDatabase;
use Tests\TestCase;

/**
 * Slice 11B (keputusan 3a 4a) — backup terenkripsi BACKUP_KEY, restore, retensi 30 harian + 12 bulanan.
 * Dump memakai transaksi sendiri, jadi test ini commit data (lihat CommitsToTestDatabase).
 */
class BackupTest extends TestCase
{
    use CommitsToTestDatabase;

    private string $dir;

    private string $privateFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCommittedDatabase();

        $this->dir = storage_path('framework/testing/backups-'.uniqid());
        $this->privateFile = storage_path('app/private/backup-test/'.uniqid().'.jpg');
        config(['backup.path' => $this->dir, 'backup.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->beforeApplicationDestroyed(function () {
            File::deleteDirectory($this->dir);
            File::deleteDirectory(dirname($this->privateFile));
            File::deleteDirectory(storage_path('framework/testing/restore-files'));
        });
    }

    public function test_backup_is_encrypted_and_restores_database_and_files(): void
    {
        $customer = Customer::factory()->create(['name' => 'Pelanggan Rahasia Backup']);
        // Kolom generated (order_assignments.active_order_id) tidak boleh ikut di-INSERT saat restore.
        $order = Order::factory()->create();
        $order->assignments()->create([
            'technician_id' => User::factory()->teknisi()->create()->id,
            'assigned_by' => User::factory()->create()->id, 'started_at' => now(),
        ]);
        File::ensureDirectoryExists(dirname($this->privateFile));
        File::put($this->privateFile, 'isi-foto-asli');

        $this->artisan('nayla:backup')->assertSuccessful();

        $files = glob($this->dir.'/nayla-backup-*.nsbk');
        $this->assertCount(1, $files);
        $raw = (string) file_get_contents($files[0]);
        $this->assertStringStartsWith('NSBK1', $raw);
        $this->assertStringNotContainsString('Pelanggan Rahasia Backup', $raw);
        $this->assertStringNotContainsString('isi-foto-asli', $raw);
        $this->assertStringNotContainsString('CREATE TABLE', $raw);

        // Data hilang setelah backup → restore darurat ke database aplikasi mengembalikannya.
        DB::table('customers')->where('id', $customer->id)->delete();
        $restoreFiles = storage_path('framework/testing/restore-files');

        $this->artisan('nayla:backup-restore', [
            'file' => $files[0], '--database' => DB::connection()->getDatabaseName(),
            '--overwrite-current' => true, '--files-to' => $restoreFiles,
        ])->expectsConfirmation('Semua data di '.DB::connection()->getDatabaseName().' akan DIGANTI isi backup. Lanjut?', 'yes')
            ->assertSuccessful();

        $this->assertSame('Pelanggan Rahasia Backup', DB::table('customers')->where('id', $customer->id)->value('name'));
        $this->assertSame($order->id, (int) DB::table('order_assignments')->where('order_id', $order->id)->value('active_order_id'));
        $this->assertSame('isi-foto-asli', File::get($restoreFiles.'/backup-test/'.basename($this->privateFile)));
    }

    public function test_restore_refuses_wrong_key_tampering_and_current_database_without_flag(): void
    {
        $this->artisan('nayla:backup')->assertSuccessful();
        $file = glob($this->dir.'/nayla-backup-*.nsbk')[0];
        $current = DB::connection()->getDatabaseName();

        $this->artisan('nayla:backup-restore', ['file' => $file, '--database' => $current])
            ->expectsOutputToContain('sedang dipakai aplikasi')->assertFailed();

        // File diubah satu byte → ditolak, database tidak disentuh.
        $tampered = $this->dir.'/tampered.nsbk';
        $bytes = (string) file_get_contents($file);
        $bytes[100] = chr(ord($bytes[100]) ^ 1);
        file_put_contents($tampered, $bytes);
        $this->artisan('nayla:backup-restore', ['file' => $tampered, '--database' => 'nayla_restore_check'])
            ->expectsOutputToContain('kunci salah atau file diubah')->assertFailed();

        // File terpotong → ditolak.
        file_put_contents($tampered, substr((string) file_get_contents($file), 0, -20));
        $this->artisan('nayla:backup-restore', ['file' => $tampered, '--database' => 'nayla_restore_check'])
            ->expectsOutputToContain('terpotong')->assertFailed();

        config(['backup.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->artisan('nayla:backup-restore', ['file' => $file, '--database' => 'nayla_restore_check'])
            ->expectsOutputToContain('kunci salah')->assertFailed();

        config(['backup.key' => null]);
        $this->artisan('nayla:backup')->expectsOutputToContain('BACKUP_KEY belum diisi')->assertFailed();
    }

    public function test_retention_keeps_30_daily_and_12_monthly(): void
    {
        File::ensureDirectoryExists($this->dir);
        $start = now('Asia/Jakarta')->startOfDay()->setTime(2, 0);
        // 2 backup per hari selama 400 hari terakhir.
        for ($day = 0; $day < 400; $day++) {
            foreach ([2, 14] as $hour) {
                File::put($this->dir.'/nayla-backup-'.$start->copy()->subDays($day)->setTime($hour, 0)->format('Ymd-His').'.nsbk', 'x');
            }
        }
        File::put($this->dir.'/catatan.txt', 'bukan backup');

        app(BackupManager::class)->prune();

        $kept = array_keys(app(BackupManager::class)->list());
        $days = array_unique(array_map(fn ($n) => substr($n, 13, 8), $kept));
        $months = array_unique(array_map(fn ($n) => substr($n, 13, 6), $kept));

        // Hanya backup terbaru per hari yang disimpan.
        $this->assertCount(count($days), $kept);
        $this->assertContains('nayla-backup-'.$start->copy()->setTime(14, 0)->format('Ymd-His').'.nsbk', $kept);
        // 30 hari terakhir lengkap + 1 per bulan untuk 12 bulan terakhir.
        for ($day = 0; $day < 30; $day++) {
            $this->assertContains($start->copy()->subDays($day)->format('Ymd'), $days);
        }
        $this->assertCount(12, $months);
        $this->assertContains($start->copy()->startOfMonth()->subMonths(11)->format('Ym'), $months);
        $this->assertNotContains($start->copy()->startOfMonth()->subMonths(12)->format('Ym'), $months);
        $this->assertFileExists($this->dir.'/catatan.txt');
    }

    public function test_backup_is_copied_offsite_and_server_keeps_only_recent_copies(): void
    {
        Storage::fake('offsite');
        config(['backup.offsite_disk' => 'offsite']);
        File::ensureDirectoryExists($this->dir);
        foreach (range(1, 5) as $day) {
            File::put($this->dir.'/nayla-backup-'.now('Asia/Jakarta')->subDays($day)->format('Ymd').'-020000.nsbk', 'lama');
        }

        $this->artisan('nayla:backup')->expectsOutputToContain('Salinan luar server: nayla-backups/')->assertSuccessful();

        $local = app(BackupManager::class)->list();
        $this->assertCount(3, $local);
        $newest = array_key_first($local);
        Storage::disk('offsite')->assertExists('nayla-backups/'.$newest);
        $this->assertSame(filesize($this->dir.'/'.$newest), Storage::disk('offsite')->size('nayla-backups/'.$newest));
        // Isi salinan tetap terenkripsi (bukan zip polos).
        $this->assertStringNotContainsString('database.sql', Storage::disk('offsite')->get('nayla-backups/'.$newest));
    }

    public function test_offsite_failure_keeps_full_local_retention_and_fails(): void
    {
        $blocker = $this->dir.'-blocker';
        File::put($blocker, 'bukan folder');
        $this->beforeApplicationDestroyed(fn () => File::delete($blocker));
        config([
            'filesystems.disks.broken' => ['driver' => 'local', 'root' => $blocker.'/sub', 'throw' => true],
            'backup.offsite_disk' => 'broken',
        ]);
        File::ensureDirectoryExists($this->dir);
        foreach (range(1, 5) as $day) {
            File::put($this->dir.'/nayla-backup-'.now('Asia/Jakarta')->subDays($day)->format('Ymd').'-020000.nsbk', 'lama');
        }

        $this->artisan('nayla:backup')->expectsOutputToContain('Kirim backup ke luar server gagal')->assertFailed();

        $this->assertCount(6, app(BackupManager::class)->list());
    }

    public function test_offsite_retention_keeps_30_daily_and_12_monthly(): void
    {
        Storage::fake('offsite');
        config(['backup.offsite_disk' => 'offsite']);
        $start = now('Asia/Jakarta')->startOfDay()->setTime(2, 0);
        for ($day = 0; $day < 400; $day++) {
            Storage::disk('offsite')->put('nayla-backups/nayla-backup-'.$start->copy()->subDays($day)->format('Ymd-His').'.nsbk', 'x');
        }
        Storage::disk('offsite')->put('nayla-backups/catatan.txt', 'bukan backup');

        app(OffsiteBackup::class)->prune();

        $kept = BackupManager::sortByStamp(array_map('basename', Storage::disk('offsite')->files('nayla-backups')));
        $months = array_unique(array_map(fn ($stamp) => substr($stamp, 0, 6), $kept));
        $this->assertCount(12, $months);
        $this->assertContains($start->format('Ymd-His'), array_map(fn ($n) => substr($n, 13, 15), array_keys($kept)));
        $this->assertLessThanOrEqual(30 + 12, count($kept));
        Storage::disk('offsite')->assertExists('nayla-backups/catatan.txt');
    }
}
