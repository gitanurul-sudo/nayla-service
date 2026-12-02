<?php

namespace App\Modules\Tracking\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Tracking\Models\OrderPublication;
use App\Modules\Tracking\Services\PublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Admin mempublikasikan update untuk pelanggan (Slice 4, keputusan 2a). Pesanan ter-scope cabang. */
class AdminPublicationController extends Controller
{
    public function store(Request $request, Order $order, PublicationService $publications): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'public_note' => ['nullable', 'string', 'max:'.OrderPublication::NOTE_MAX],
        ]);

        $publications->publish($order, $data['public_note'] ?? null, $request->user());

        return redirect()
            ->to(route('admin.pesanan.show', $order).'#update-pelanggan')
            ->with('status', 'Update dipublikasikan. Pelanggan bisa melihatnya di Cek Status.');
    }
}
