<?php

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchases\Imports\StockImportException;
use App\Modules\Purchases\Imports\StockImportFile;
use App\Modules\Purchases\Imports\StockImportPlan;
use App\Modules\Purchases\Imports\StockImportService;
use App\Modules\Purchases\Imports\StockImportTemplate;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Requests\UploadStockImportRequest;
use App\Support\Branches\TrustedBranchResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import stok dari file (Slice 13B): unggah → pratinjau (error per baris) → simpan.
 * Admin untuk tokonya sendiri, Owner untuk toko mana pun lewat /owner/toko/{kode} (Workspace).
 * Isi file disimpan sementara di cache (30 menit) dan hanya bisa dibuka pengunggah di toko yang sama.
 */
class StockImportController extends Controller
{
    private const TTL_SECONDS = 1800;

    public function create(): View
    {
        return view('admin.sparepart.import', [
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'today' => CarbonImmutable::now(config('orders.number_timezone'))->toDateString(),
        ]);
    }

    public function template(StockImportTemplate $template): BinaryFileResponse
    {
        return response()->download($template->write(), 'template-import-sparepart.xlsx')->deleteFileAfterSend();
    }

    public function upload(UploadStockImportRequest $request, StockImportFile $reader, TrustedBranchResolver $branches): RedirectResponse
    {
        $file = $request->file('file');

        try {
            $rows = $reader->read((string) $file->getRealPath(), (string) $file->getClientOriginalExtension());
        } catch (StockImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        $token = (string) Str::uuid();
        Cache::put($this->key($token), [
            'user_id' => (int) $request->user()->getKey(),
            'branch_id' => $branches->forWrite(),
            'mode' => $request->validated('mode'),
            'meta' => $request->meta(),
            'file' => mb_substr($file->getClientOriginalName(), 0, 120),
            'rows' => $rows,
        ], self::TTL_SECONDS);

        return $this->toWorkspace('sparepart.import.preview', ['token' => $token]);
    }

    public function preview(Request $request, string $token, StockImportPlan $plan, TrustedBranchResolver $branches): View|RedirectResponse
    {
        $data = $this->load($request, $token, $branches);
        if ($data === null) {
            return $this->toWorkspace('sparepart.import')->withErrors(['file' => 'Pratinjau sudah kedaluwarsa atau sudah disimpan. Unggah ulang file.']);
        }

        return view('admin.sparepart.import-preview', [
            'token' => $token,
            'data' => $data,
            'plan' => $plan->build($data['rows'], $data['mode']),
            'supplier' => $data['meta']['supplier_id'] ? Supplier::query()->find($data['meta']['supplier_id'], ['id', 'name']) : null,
        ]);
    }

    public function store(Request $request, string $token, StockImportService $import, TrustedBranchResolver $branches): RedirectResponse
    {
        $lock = Cache::lock('stock-import-lock:'.$token, 120);
        if (! $lock->get()) {
            return $this->toWorkspace('sparepart')->with('status', 'Import sedang diproses.');
        }

        try {
            $data = $this->load($request, $token, $branches);
            if ($data === null) {
                return $this->toWorkspace('sparepart.import')->withErrors(['file' => 'Pratinjau sudah kedaluwarsa atau sudah disimpan. Unggah ulang file.']);
            }

            $result = $import->import($data['rows'], $data['mode'], $data['meta'], $request->user(), $token);
            Cache::forget($this->key($token));
        } finally {
            $lock->release();
        }

        $s = $result['summary'];
        $message = "Import selesai: {$s['rows']} baris, {$s['new_parts']} sparepart baru, {$s['stocked']} sparepart bertambah stok ({$s['quantity']} pcs)"
            .($s['skipped'] > 0 ? ", {$s['skipped']} dilewati karena sudah punya stok" : '').'.';

        return $result['purchase'] !== null
            ? $this->toWorkspace('pembelian.show', $result['purchase'])->with('status', $message)
            : $this->toWorkspace('sparepart')->with('status', $message);
    }

    /** @return array<string, mixed>|null */
    private function load(Request $request, string $token, TrustedBranchResolver $branches): ?array
    {
        $data = Cache::get($this->key($token));

        return is_array($data)
            && $data['user_id'] === (int) $request->user()->getKey()
            && $data['branch_id'] === $branches->forWrite()
            ? $data : null;
    }

    private function key(string $token): string
    {
        return 'stock-import:'.$token;
    }
}
