<?php

namespace App\Modules\Reports\Console;

use App\Modules\Reports\Queries\DailyReport;
use App\Modules\Reports\Services\StoreClosingService;
use App\Support\Branches\Branch;
use App\Support\Branches\SystemBranchContext;
use Illuminate\Console\Command;

/**
 * Slice 12C (5a): jam 23:00 WIB, cabang aktif yang belum Tutup Toko hari ini dicatat
 * "Tidak ditutup" lalu Owner diberi notifikasi. Aman dijalankan ulang (cabang yang sudah
 * punya catatan dilewati).
 */
class MarkUnclosedStoresCommand extends Command
{
    protected $signature = 'nayla:mark-unclosed-stores';

    protected $description = 'Tandai toko yang belum ditutup hari ini sebagai "Tidak ditutup" dan beri tahu Owner.';

    public function handle(SystemBranchContext $system, StoreClosingService $closings): int
    {
        $date = DailyReport::today();
        $marked = 0;

        foreach (Branch::query()->active()->orderBy('code')->get() as $branch) {
            if ($system->run($branch, fn () => $closings->markNotClosed($date)) !== null) {
                $marked++;
                $this->line("{$branch->code}: tidak ditutup");
            }
        }

        $this->info("Selesai: {$marked} toko ditandai tidak ditutup ({$date->format('d/m/Y')}).");

        return self::SUCCESS;
    }
}
