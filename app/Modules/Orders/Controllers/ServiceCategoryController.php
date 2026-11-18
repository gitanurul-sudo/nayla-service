<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Requests\SaveServiceCategoryRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Kategori layanan (SRS §14.4.1, DEC-25; keputusan D6/D7/D12). Data global
 * lintas cabang; hanya Admin (dijaga middleware role:admin pada grup route Admin).
 * Tidak ada aksi hapus: kategori dinonaktifkan agar riwayat pesanan tetap utuh.
 */
class ServiceCategoryController extends Controller
{
    public const PER_PAGE = 15;

    public function index(): View|RedirectResponse
    {
        $categories = ServiceCategory::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(self::PER_PAGE);

        // Halaman di luar jangkauan (mis. ?page=99) diarahkan ke halaman terakhir
        // agar daftar tidak tampil kosong padahal data masih ada.
        if ($categories->isEmpty() && $categories->currentPage() > 1 && $categories->total() > 0) {
            return redirect()->route('admin.kategori-layanan', ['page' => $categories->lastPage()]);
        }

        return view('admin.kategori-layanan.index', [
            'categories' => $categories,
            'total' => $categories->total(),
            'activeTotal' => ServiceCategory::query()->active()->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.kategori-layanan.form', ['category' => new ServiceCategory]);
    }

    public function store(SaveServiceCategoryRequest $request): RedirectResponse
    {
        $this->guardDuplicateName(fn () => ServiceCategory::query()->create($request->categoryData()));

        return redirect()
            ->route('admin.kategori-layanan')
            ->with('status', 'Kategori layanan berhasil ditambahkan.');
    }

    public function edit(ServiceCategory $serviceCategory): View
    {
        return view('admin.kategori-layanan.form', ['category' => $serviceCategory]);
    }

    public function update(SaveServiceCategoryRequest $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->guardDuplicateName(fn () => $serviceCategory->update($request->categoryData()));

        return redirect()
            ->route('admin.kategori-layanan')
            ->with('status', 'Kategori layanan berhasil diperbarui.');
    }

    public function activate(ServiceCategory $serviceCategory): RedirectResponse
    {
        $serviceCategory->activate();

        return redirect()
            ->route('admin.kategori-layanan')
            ->with('status', 'Kategori "'.$serviceCategory->name.'" diaktifkan.');
    }

    public function deactivate(ServiceCategory $serviceCategory): RedirectResponse
    {
        $serviceCategory->deactivate();

        return redirect()
            ->route('admin.kategori-layanan')
            ->with('status', 'Kategori "'.$serviceCategory->name.'" dinonaktifkan. Data tetap tersimpan.');
    }

    /**
     * UNIQUE(name) di database adalah pengaman utama. Bila dua Admin menyimpan nama
     * yang sama bersamaan, validasi keduanya bisa lolos; penyimpanan kedua ditolak
     * database dan diubah menjadi error validasi, bukan HTTP 500. Pelanggaran
     * constraint lain dilempar ulang apa adanya.
     *
     * @param  callable(): mixed  $save
     */
    private function guardDuplicateName(callable $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException $exception) {
            if (! self::isDuplicateName($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => SaveServiceCategoryRequest::DUPLICATE_NAME_MESSAGE,
            ]);
        }
    }

    private static function isDuplicateName(UniqueConstraintViolationException $exception): bool
    {
        $message = $exception->getMessage();

        // MySQL/PostgreSQL menyebut nama index; SQLite menyebut tabel.kolom.
        return str_contains($message, 'service_categories_name_unique')
            || str_contains($message, 'service_categories.name');
    }
}
