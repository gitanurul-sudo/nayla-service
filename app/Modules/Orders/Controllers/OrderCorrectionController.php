<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Orders\Requests\CorrectOrderRequest;
use App\Modules\Orders\Services\OrderCorrectionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Koreksi data penerimaan oleh Admin dengan alasan (G12, G12a; AC-47).
 * Bukan "edit biasa": hanya field G12a, setiap perubahan tercatat.
 */
class OrderCorrectionController extends Controller
{
    public function edit(Order $order, ActiveServiceCategories $categories): View
    {
        $options = collect($categories->all());

        // Kategori lama yang sudah nonaktif tetap bisa dipertahankan (AC-20).
        if ($order->service_category_id && ! $options->contains('id', (int) $order->service_category_id)) {
            $current = ServiceCategory::query()->find($order->service_category_id, ['id', 'name']);
            if ($current) {
                $options->push(['id' => (int) $current->id, 'name' => $current->name.' (nonaktif)']);
            }
        }

        return view('admin.pesanan.koreksi', [
            'order' => $order,
            'categories' => $options,
            'serviceModes' => ServiceMode::cases(),
        ]);
    }

    public function update(CorrectOrderRequest $request, Order $order, OrderCorrectionService $corrections): RedirectResponse
    {
        $changed = $corrections->correct($order, $request->correctedValues(), $request->validated('reason'), $request->user());

        if ($changed === 0) {
            return back()->withInput()->withErrors(['reason' => 'Tidak ada data yang berubah.']);
        }

        return redirect()
            ->route('admin.pesanan.show', $order)
            ->with('status', "Koreksi tersimpan ({$changed} field).");
    }

    /**
     * Ganti cepat Ditunggu <-> Ditinggal (pelanggan berubah pikiran). Tetap
     * tercatat di riwayat koreksi dengan alasan otomatis.
     */
    public function switchMode(Request $request, Order $order, OrderCorrectionService $corrections): RedirectResponse
    {
        if ($order->service_status->isTerminal()) {
            return back()->withErrors(['service_mode' => 'Pesanan sudah ditutup, mode layanan tidak bisa diubah.']);
        }

        $target = $order->service_mode === ServiceMode::Ditunggu ? ServiceMode::Ditinggal : ServiceMode::Ditunggu;
        $corrections->correct($order, ['service_mode' => $target], 'Pelanggan mengganti mode layanan.', $request->user());

        return redirect()
            ->route('admin.pesanan.show', $order)
            ->with('status', 'Mode layanan diubah menjadi '.$target->label().'.');
    }
}
