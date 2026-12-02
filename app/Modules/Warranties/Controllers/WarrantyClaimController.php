<?php

namespace App\Modules\Warranties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Warranties\Enums\ClaimDecision;
use App\Modules\Warranties\Services\ClaimService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Keputusan klaim garansi oleh Admin cabang pesanan (Slice 7B). */
class WarrantyClaimController extends Controller
{
    public function decide(Request $request, Order $order, ClaimService $claims): RedirectResponse
    {
        Gate::authorize('manage', $order);

        $data = $request->validate([
            'decision' => ['required', Rule::in([ClaimDecision::Valid->value, ClaimDecision::TidakValid->value])],
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        $decision = ClaimDecision::from($data['decision']);
        $claims->decide($order, $decision, $data['decision_note'] ?? null, $request->user());

        return redirect()->to(route('admin.pesanan.show', $order).'#garansi')->with('status', $decision === ClaimDecision::Valid
            ? 'Klaim valid. Pesanan lanjut Dalam Perbaikan dengan tagihan Rp 0.'
            : 'Klaim tidak valid dicatat. Lanjutkan dengan penawaran berbayar biasa atau batalkan pesanan.');
    }
}
