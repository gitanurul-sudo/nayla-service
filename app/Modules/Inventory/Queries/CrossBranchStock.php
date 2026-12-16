<?php

namespace App\Modules\Inventory\Queries;

use App\Modules\Inventory\Models\StockBalance;
use App\Support\Branches\Branch;
use App\Support\Branches\StaffBranchScope;
use Illuminate\Support\Collection;

/**
 * PENGECUALIAN ISOLASI CABANG yang disetujui pemilik (2 Des 2026; ADR-001 §9):
 * Admin boleh MELIHAT stok tersedia sparepart di semua cabang aktif, mis. LCD
 * habis di ITC → terlihat Serpong punya 2.
 *
 * Batasan (dijaga di sini dan diuji):
 * - Baca saja; tidak ada jalur tulis lintas cabang.
 * - Hanya angka saldo tersedia per cabang aktif; tanpa ledger, petugas, atau alasan.
 * - Dipakai hanya untuk tampilan Admin (route role:admin): katalog sparepart dan pilihan
 * sparepart di diagnosis Admin (DiagnosisPage dengan forAdmin = true).
 * - Terdaftar di BYPASS_EXCEPTIONS BranchIsolationArchitectureTest.
 */
final class CrossBranchStock
{
    /**
     * Per sparepart: daftar saldo tiap cabang aktif, urut kode cabang.
     *
     * @param  list<int>  $sparePartIds
     * @return Collection<int, Collection<int, array{branch_id: int, code: string, name: string, available: int}>>
     */
    public function forParts(array $sparePartIds): Collection
    {
        if ($sparePartIds === []) {
            return collect();
        }

        $branches = Branch::query()->active()->orderBy('code')->get(['id', 'code', 'name']);

        $balances = StockBalance::query()
            ->withoutGlobalScope(StaffBranchScope::class)
            ->whereIn('spare_part_id', $sparePartIds)
            ->whereIn('branch_id', $branches->modelKeys())
            ->get(['branch_id', 'spare_part_id', 'available'])
            ->groupBy('spare_part_id');

        return collect($sparePartIds)->mapWithKeys(fn (int $partId) => [
            $partId => $branches->map(fn (Branch $branch) => [
                'branch_id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'short' => $branch->short_name,
                'available' => (int) ($balances->get($partId)?->firstWhere('branch_id', $branch->id)?->available ?? 0),
            ]),
        ]);
    }
}
