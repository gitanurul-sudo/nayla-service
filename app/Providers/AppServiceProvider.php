<?php

namespace App\Providers;

use App\Support\Branches\OwnerBranchContext;
use App\Support\Branches\PublicBranchContext;
use App\Support\Branches\SystemBranchContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Konteks cabang sistem menyimpan status selama run(); scoped agar
        // tidak bocor antar request/job (ADR-001 §7.3 C, §7.4).
        $this->app->scoped(SystemBranchContext::class);
        // Pilihan toko pelanggan (OD-04) berlaku untuk satu request saja.
        $this->app->scoped(PublicBranchContext::class);
        // Cabang yang sedang dilihat Owner (Slice 10) hanya selama run() di request ini.
        $this->app->scoped(OwnerBranchContext::class);
    }

    public function boot(): void
    {
        Vite::createAssetPathsUsing(function ($path, $secure) {
            return '/'.ltrim($path, '/');
        });

        // CSP (follow-up 11A): `<script @nonce>` -> nonce="..." per request (lihat SecurityHeaders).
        Blade::directive('nonce', fn () => '<?php echo \'nonce="\'.e((string) \Illuminate\Support\Facades\Vite::cspNonce()).\'"\'; ?>');

        // Slice 11B: backup harian terenkripsi (butuh cron schedule:run di server, OD-27).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('nayla:backup')
                ->dailyAt((string) config('backup.schedule_at'))
                ->timezone('Asia/Jakarta')
                ->withoutOverlapping()
                ->onOneServer();
        });
    }
}
