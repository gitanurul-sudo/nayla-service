<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPhoto;
use App\Modules\Orders\Requests\AddOrderPhotosRequest;
use App\Modules\Orders\Services\AdditionalPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto pesanan (D2, G14, G14a, O5; AC-04, AC-48, AC-49).
 * File di disk privat, hanya lewat route ber-auth; {order} ter-scope cabang.
 * Tidak ada route hapus/ganti foto.
 */
class OrderPhotoController extends Controller
{
    public function show(Order $order, OrderPhoto $photo): StreamedResponse
    {
        return $this->stream($order, $photo);
    }

    /** Akun Teknisi: hanya selama penugasan aktif (D5, G1b); selain itu 404. */
    public function showForTechnician(Order $order, OrderPhoto $photo): StreamedResponse
    {
        Gate::authorize('viewSensitiveAsTechnician', $order);

        return $this->stream($order, $photo);
    }

    private function stream(Order $order, OrderPhoto $photo): StreamedResponse
    {
        abort_unless((int) $photo->order_id === (int) $order->getKey(), 404);

        $disk = Storage::disk($photo->disk);
        abort_unless($disk->exists($photo->path), 404);

        // Foto pelanggan bersifat pribadi: tidak boleh disimpan cache bersama/proxy.
        return $disk->response($photo->path, null, [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(AddOrderPhotosRequest $request, Order $order, AdditionalPhotoService $photos): RedirectResponse
    {
        $count = $photos->add($order, $request->photos(), $request->user());

        return redirect()
            ->route('admin.pesanan.show', $order)
            ->with('status', "{$count} foto tambahan berhasil disimpan.");
    }
}
