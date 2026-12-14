<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\PriceList\SupplierPriceListException;
use App\Modules\Inventory\PriceList\SupplierPriceListPlan;
use App\Modules\Inventory\PriceList\SupplierPriceListReader;
use App\Modules\Inventory\PriceList\SupplierPriceListService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Update harga dari Excel supplier (CR-UJI-31): unggah → pratinjau (naik/turun/baru) → simpan.
 * Harga katalog global, jadi tidak terikat cabang; Admin dan Owner (lewat menu toko) boleh.
 * Hasil baca disimpan sementara di cache 30 menit dan hanya bisa dibuka akun pengunggah.
 */
class SupplierPriceListController extends Controller
{
    public const MAX_KB = 5120;

    private const TTL_SECONDS = 1800;

    private const ROWS_PER_PAGE = 50;

    public function create(): View
    {
        return view('admin.sparepart.harga-supplier');
    }

    public function upload(Request $request, SupplierPriceListReader $reader): RedirectResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'max:'.self::MAX_KB, 'extensions:xlsx']],
            ['file.extensions' => 'File harus .xlsx (Excel daftar harga dari supplier).', 'file.max' => 'File maksimal 5 MB.'],
        );
        $file = $request->file('file');

        try {
            $read = $reader->read((string) $file->getRealPath());
        } catch (SupplierPriceListException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $token = (string) Str::uuid();
        Cache::put($this->key($token), [
            'user_id' => (int) $request->user()->getKey(),
            'file' => mb_substr($file->getClientOriginalName(), 0, 120),
            'choices' => [],
            'edits' => [],
        ] + $read, self::TTL_SECONDS);

        return $this->toWorkspace('sparepart.harga-supplier.preview', ['token' => $token]);
    }

    public function preview(Request $request, string $token, SupplierPriceListPlan $plan): View|RedirectResponse
    {
        $data = $this->load($request, $token);
        if ($data === null) {
            return $this->expired();
        }

        $unclear = array_values(array_filter($data['columns'], fn (array $column) => $column['role'] === null));
        $unclearIds = array_flip(array_column($unclear, 'id'));
        $rows = $this->rows($data);
        $unclearRows = array_values(array_filter($rows, function (array $row) use ($unclearIds) {
            foreach (array_keys($row['cells']) as $col) {
                if (isset($unclearIds[$row['sheet'].'|'.$col])) {
                    return true;
                }
            }

            return false;
        }));

        // Ringan: hanya satu sheet yang dibuka, 50 barang per halaman (ratusan kotak isian sekaligus bikin browser macet).
        $groups = collect($unclearRows)->groupBy('sheet');
        $sheet = (string) $request->query('sheet', '');
        $sheet = $groups->has($sheet) ? $sheet : $groups->keys()->first();
        $pages = $sheet === null ? 0 : (int) ceil($groups[$sheet]->count() / self::ROWS_PER_PAGE);
        $page = min(max(1, (int) $request->query('hal', 1)), max(1, $pages));
        $catalog = SparePart::query()
            ->whereIn('price_list_key', $sheet === null ? [] : $groups[$sheet]->pluck('key')->all())
            ->get(['price_list_key', ...SparePart::PRICE_FIELDS])
            ->keyBy('price_list_key');

        return view('admin.sparepart.harga-supplier-preview', [
            'token' => $token,
            'data' => $data,
            'unclear' => $unclear,
            'unclearCounts' => $groups->map->count(),
            'openSheet' => $sheet,
            'openRows' => $sheet === null ? collect() : $groups[$sheet]->forPage($page, self::ROWS_PER_PAGE)->values(),
            'page' => $page,
            'pages' => $pages,
            'catalog' => $catalog,
            'plan' => $plan->build($rows, $data['picks'] ?? []),
        ]);
    }

    /**
     * Arti angka di kolom yang judulnya tidak jelas + koreksi harga per barang. Isian disimpan di pratinjau
     * (belum ke katalog) supaya tidak hilang saat pilihan diterapkan.
     */
    public function choose(Request $request, string $token): RedirectResponse
    {
        $request->validate($this->rules(), $this->messages());
        $data = $this->load($request, $token);
        if ($data === null) {
            return $this->expired();
        }

        $ids = array_column(array_filter($data['columns'], fn (array $column) => $column['role'] === null), 'id');
        $data['choices'] = array_intersect_key((array) $request->input('choice', []), array_flip($ids)) + $data['choices'];
        $data['edits'] = $this->mergeEdits($data, $request);
        $data['picks'] = $this->picks($data, $request);
        Cache::put($this->key($token), $data, self::TTL_SECONDS);

        $back = array_filter(['token' => $token, 'sheet' => $request->string('sheet')->limit(60, '')->toString(), 'hal' => (int) $request->input('goto_page', $request->input('hal', 0))]);
        if ($request->filled('goto_sheet')) {
            $back = array_filter(['token' => $token, 'sheet' => $request->string('goto_sheet')->limit(60, '')->toString()]);
        }

        return $this->toWorkspace('sparepart.harga-supplier.preview', $back)->with('status', 'Isian disimpan sementara. Lanjutkan, lalu klik Simpan harga.');
    }

    public function store(Request $request, string $token, SupplierPriceListService $service): RedirectResponse
    {
        $request->validate($this->rules(), $this->messages());

        $lock = Cache::lock('price-list-lock:'.$token, 120);
        if (! $lock->get()) {
            return $this->toWorkspace('sparepart')->with('status', 'Update harga sedang diproses.');
        }

        try {
            $data = $this->load($request, $token);
            if ($data === null) {
                return $this->expired();
            }
            $data['edits'] = $this->mergeEdits($data, $request);
            $result = $service->apply($this->rows($data), (array) $request->input('decision', []), $request->user(), $this->picks($data, $request));
            Cache::forget($this->key($token));
        } finally {
            $lock->release();
        }

        return $this->toWorkspace('sparepart')->with('status', "Harga supplier disimpan: {$result['updated']} harga berubah, "
            ."{$result['linked']} dihubungkan ke barang lama, {$result['created']} barang baru"
            .($result['skipped'] > 0 ? ", {$result['skipped']} dilewati" : '').'.');
    }

    /**
     * Harga per baris: hasil baca + arti kolom pilihan + isian pengguna.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function rows(array $data): array
    {
        return SupplierPriceListReader::withEdits(SupplierPriceListReader::priced($data, $data['choices']), $data['edits'] ?? []);
    }

    /**
     * Isian baru menimpa isian lama per kolom harga (browser hanya mengirim kotak yang diubah).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, int|null>>
     */
    private function mergeEdits(array $data, Request $request): array
    {
        $edits = $data['edits'] ?? [];
        foreach (SupplierPriceListReader::edits((array) $request->input('price', [])) as $key => $fields) {
            $edits[$key] = $fields + ($edits[$key] ?? []);
        }

        return $edits;
    }

    /**
     * Pilihan harga barang dobel (id barang → kunci baris), pilihan baru menimpa yang lama.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function picks(array $data, Request $request): array
    {
        return array_filter((array) $request->input('twin', []), 'is_string') + ($data['picks'] ?? []);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'choice' => ['nullable', 'array', 'max:200'],
            'choice.*' => ['string', Rule::in([...SupplierPriceListReader::ROLES, 'ignore'])],
            'decision' => ['nullable', 'array', 'max:'.SupplierPriceListReader::MAX_ROWS],
            'decision.*' => ['string', Rule::in([SupplierPriceListPlan::DECISION_NEW, SupplierPriceListPlan::DECISION_LINK, SupplierPriceListPlan::DECISION_SKIP])],
            'price' => ['nullable', 'array', 'max:'.SupplierPriceListReader::MAX_ROWS],
            'twin' => ['nullable', 'array', 'max:'.SupplierPriceListReader::MAX_ROWS],
            'twin.*' => ['nullable', 'string', 'size:40'],
            'price.*' => ['array:'.implode(',', SparePart::PRICE_FIELDS)],
            'price.*.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['price.*.*.integer' => 'Harga harus angka Rupiah tanpa titik (contoh 150000).', 'price.*.*.max' => 'Harga terlalu besar.', 'price.*.*.min' => 'Harga tidak boleh minus.'];
    }

    /** @return array<string, mixed>|null */
    private function load(Request $request, string $token): ?array
    {
        $data = Cache::get($this->key($token));

        return is_array($data) && $data['user_id'] === (int) $request->user()->getKey() ? $data : null;
    }

    private function expired(): RedirectResponse
    {
        return $this->toWorkspace('sparepart.harga-supplier')
            ->withErrors(['file' => 'Pratinjau sudah kedaluwarsa atau sudah disimpan. Unggah ulang file.']);
    }

    private function key(string $token): string
    {
        return 'price-list:'.$token;
    }
}
