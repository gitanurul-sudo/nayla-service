<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use App\Modules\Reports\Queries\OwnerStock;
use App\Modules\Reports\Support\CsvExport;
use App\Support\Audit\SecurityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stok sparepart semua cabang untuk Owner (Slice 12A): tabel stok, daftar belanja, riwayat harga modal.
 * Baca saja; tidak ada aksi ubah stok dari halaman Owner.
 */
class OwnerStockController extends Controller
{
    public const STATUSES = [
        'perlu' => 'Perlu belanja',
        'habis' => 'Habis',
        'menipis' => 'Menipis',
        'segera' => 'Segera habis (≤ 7 hari)',
        'semua' => 'Semua',
    ];

    public const PER_PAGE = 50;

    public function index(Request $request, OwnerStock $stock): View
    {
        $filters = $this->filters($request);
        $matrix = $stock->matrix();
        $rows = $this->filterRows($matrix['rows'], $filters);
        // Katalog ribuan barang: tabel dipecah per halaman, kembali ke tabel saat pindah halaman.
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paged = (new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page, [
            'path' => $request->url(), 'fragment' => 'stok-tabel',
        ]))->withQueryString();
        $counts = array_count_values(array_column($matrix['rows'], 'worst'));

        return view('owner.stok', [
            'branches' => $matrix['branches'],
            'rows' => $paged,
            'filteredCount' => count($rows),
            'counts' => $counts,
            'allRows' => $matrix['rows'],
            'shopping' => $stock->shoppingList($matrix['rows']),
            'categories' => SparePartCategory::query()->orderBy('name')->pluck('name'),
            'filters' => $filters,
            'statuses' => self::STATUSES,
        ]);
    }

    public function export(Request $request, OwnerStock $stock): StreamedResponse
    {
        $matrix = $stock->matrix();
        $branches = $matrix['branches']->keyBy('id');
        app(SecurityAudit::class)->record('report.inventory_exported', 'report', 0, null, $request->user());

        $lines = [];
        foreach ($stock->shoppingList($matrix['rows']) as $branchId => $list) {
            foreach ($list['items'] as $item) {
                $lines[] = [
                    $branches[$branchId]->code, $item['part']->name, $item['category'], $item['available'], $item['min_stock'],
                    $item['days_left'] ?? '', $item['suggest'], $item['last_cost'] ?? '', $item['cost'] ?? '',
                ];
            }
        }

        return CsvExport::download('daftar-belanja-'.now('Asia/Jakarta')->format('Ymd').'.csv',
            ['Cabang', 'Sparepart', 'Kategori', 'Stok', 'Stok minimum', 'Perkiraan habis (hari)', 'Saran beli', 'Harga modal terakhir (Rp)', 'Perkiraan biaya (Rp)'],
            $lines);
    }

    /** Slice 13A: buka kelola stok toko aktif pertama (/owner/toko/{kode}/sparepart). */
    public function manage(OwnerStock $stock): RedirectResponse
    {
        $branch = $stock->branches()->first();
        abort_if($branch === null, 404);

        return redirect()->route('owner.toko.sparepart', ['branch' => $branch->code]);
    }

    public function show(SparePart $part, OwnerStock $stock): View
    {
        $matrix = $stock->matrix();
        $row = collect($matrix['rows'])->first(fn (array $r) => $r['part']->is($part));

        return view('owner.stok-part', [
            'part' => $part->load('category:id,name'),
            'branches' => $matrix['branches'],
            'row' => $row,
            'history' => $stock->costHistory($part),
        ]);
    }

    /** @return array{status: string, kategori: ?string, cari: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::STATUSES))],
            'kategori' => ['nullable', 'string', 'max:100'],
            'cari' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'status' => $data['status'] ?? 'perlu',
            'kategori' => $data['kategori'] ?? null,
            'cari' => isset($data['cari']) ? trim($data['cari']) : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{status: string, kategori: ?string, cari: ?string}  $filters
     * @return list<array<string, mixed>>
     */
    private function filterRows(array $rows, array $filters): array
    {
        return array_values(array_filter($rows, function (array $row) use ($filters) {
            $status = $row['worst'];
            $statusOk = match ($filters['status']) {
                'semua' => true,
                'perlu' => in_array($status, ['habis', 'menipis', 'segera'], true),
                // Cocok bila minimal satu cabang berstatus itu.
                default => in_array($filters['status'], array_column($row['cells'], 'status'), true),
            };
            $categoryOk = $filters['kategori'] === null || $filters['kategori'] === '' || $row['category'] === $filters['kategori'];
            $searchOk = $filters['cari'] === null || $filters['cari'] === ''
                || str_contains(mb_strtolower($row['part']->name.' '.$row['part']->sku), mb_strtolower($filters['cari']));

            return $statusOk && $categoryOk && $searchOk;
        }));
    }
}
