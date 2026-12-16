<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\DeviceModel;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\SparePartCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Data master global: kategori sparepart & model HP (OD-07, OD-15; §14.4.1).
 * Tambah dan aktif/nonaktifkan; tanpa hapus agar data lama tetap utuh.
 */
class CatalogMasterController extends Controller
{
    public function index(Request $request): View
    {
        // Tab merek: jumlah model per merek; ?merek= menyaring daftar (tanpa merek = semua).
        $brands = DeviceModel::query()->selectRaw('brand, count(*) as total')->groupBy('brand')->orderBy('brand')->pluck('total', 'brand');
        $brand = $brands->keys()->first(fn (string $b) => mb_strtolower($b) === mb_strtolower((string) $request->query('merek')));

        return view('admin.sparepart.master', [
            'categories' => SparePartCategory::query()->orderByDesc('is_active')->orderBy('name')->get(),
            // Jumlah sparepart per kategori dan yang stok minimumnya masih 0 (untuk isi massal).
            'partCounts' => SparePart::query()->selectRaw('spare_part_category_id, count(*) as total, sum(case when min_stock = 0 then 1 else 0 end) as unset')
                ->groupBy('spare_part_category_id')->get()->keyBy('spare_part_category_id'),
            'deviceModels' => DeviceModel::query()
                ->when($brand, fn ($q) => $q->where('brand', $brand))
                ->orderByDesc('is_active')->orderBy('brand')->orderByRaw('length(name)')->orderBy('name')->get(),
            'brands' => $brands,
            'brand' => $brand,
            'modelTotal' => $brands->sum(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $request->merge(['name' => self::clean($request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('spare_part_categories', 'name')],
        ], ['name.unique' => 'Kategori sudah ada (termasuk yang nonaktif).']);

        SparePartCategory::query()->create($data);

        return back()->with('status', 'Kategori "'.$data['name'].'" ditambahkan.');
    }

    public function toggleCategory(SparePartCategory $category): RedirectResponse
    {
        $category->forceFill(['is_active' => ! $category->is_active])->save();

        return back()->with('status', 'Kategori "'.$category->name.'" '.($category->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    /** Masa garansi default kategori (Slice 7B, OD-18). Garansi yang sudah tersimpan tidak berubah. */
    public function categoryWarranty(Request $request, SparePartCategory $category): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['warranty_days' => ['required', 'integer', Rule::in(config('warranties.day_options'))]]);

        $category->forceFill(['warranty_days' => (int) $data['warranty_days']])->save();
        $message = 'Garansi default "'.$category->name.'" = '.($category->warranty_days ?: 'tanpa').($category->warranty_days ? ' hari.' : ' garansi.');

        // Disimpan langsung saat pilihan diubah (tanpa reload).
        return $request->expectsJson()
            ? response()->json(['message' => $message, 'warranty_days' => $category->warranty_days])
            : back()->with('status', $message);
    }

    /** Isi stok minimum semua sparepart satu kategori sekaligus; default hanya yang masih 0. */
    public function categoryMinStock(Request $request, SparePartCategory $category): RedirectResponse
    {
        $data = $request->validate(
            ['min_stock' => ['required', 'integer', 'min:0', 'max:100000'], 'only_unset' => ['nullable', 'boolean']],
            ['min_stock.*' => 'Stok minimum harus angka 0 sampai 100.000.'],
        );
        $onlyUnset = $request->boolean('only_unset');

        $changed = SparePart::query()
            ->where('spare_part_category_id', $category->id)
            ->when($onlyUnset, fn ($q) => $q->where('min_stock', 0))
            ->where('min_stock', '!=', (int) $data['min_stock'])
            ->update(['min_stock' => (int) $data['min_stock'], 'updated_at' => now()]);

        return back()->with('status', "Stok minimum {$data['min_stock']} dipasang ke {$changed} sparepart \"{$category->name}\"".($onlyUnset ? ' (yang masih 0).' : '.'));
    }

    public function storeDeviceModel(Request $request): RedirectResponse
    {
        $request->merge(['brand' => self::clean($request->input('brand')), 'name' => self::clean($request->input('name'))]);
        $data = $request->validate([
            'brand' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:100', Rule::unique('device_models', 'name')->where('brand', $request->input('brand'))],
        ], ['name.unique' => 'Model HP ini sudah ada (termasuk yang nonaktif).']);

        DeviceModel::query()->create($data);

        return back()->with('status', 'Model "'.$data['brand'].' '.$data['name'].'" ditambahkan.');
    }

    public function toggleDeviceModel(DeviceModel $deviceModel): RedirectResponse
    {
        $deviceModel->forceFill(['is_active' => ! $deviceModel->is_active])->save();

        return back()->with('status', 'Model "'.$deviceModel->label().'" '.($deviceModel->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    private static function clean(mixed $value): mixed
    {
        return is_string($value) ? preg_replace('/\s+/', ' ', trim($value)) : $value;
    }
}
