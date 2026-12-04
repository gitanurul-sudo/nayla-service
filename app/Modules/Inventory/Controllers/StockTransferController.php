<?php

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Queries\TransferBoard;
use App\Modules\Inventory\Services\StockTransferService;
use App\Support\Branches\Branch;
use App\Support\Branches\TrustedBranchResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Transfer stok antar cabang (Slice 9A). Admin cabang pengirim mengirim / membatalkan; Admin cabang
 * penerima menerima. Koordinasi antar toko lewat WhatsApp (di luar sistem).
 */
class StockTransferController extends Controller
{
    public const FORM_ROWS = 6;

    public function index(TransferBoard $board, TrustedBranchResolver $branches): View
    {
        $own = $branches->forRead();

        return view('admin.sparepart.transfer', [
            'targets' => Branch::query()->active()->where('id', '!=', $own)->orderBy('code')->get(['id', 'code', 'name']),
            'parts' => SparePart::query()->where('is_active', true)
                ->with('branchBalance:id,spare_part_id,available')->orderBy('name')->get(['id', 'name']),
            'incoming' => $board->pending($board->incoming()),
            'incomingDone' => $board->recent($board->incoming()),
            'outgoing' => $board->pending($board->outgoing()),
            'outgoingDone' => $board->recent($board->outgoing()),
            'rows' => self::FORM_ROWS,
        ]);
    }

    public function store(Request $request, StockTransferService $service): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:'.self::FORM_ROWS],
            'lines.*.to_branch_id' => ['nullable', 'integer'],
            'lines.*.spare_part_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'note' => ['nullable', 'string', 'max:'.StockTransfer::NOTE_MAX],
            'batch_token' => ['required', 'uuid'],
        ]);

        // Baris kosong diabaikan; baris setengah diisi ditolak agar tidak ada kiriman yang hilang diam-diam.
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $filled = array_filter([$line['to_branch_id'] ?? null, $line['spare_part_id'] ?? null, $line['quantity'] ?? null], fn ($v) => $v !== null && $v !== '');
            if ($filled === []) {
                continue;
            }
            if (count($filled) < 3) {
                return back()->withInput()->withErrors(['lines' => 'Baris '.($i + 1).' belum lengkap (tujuan, sparepart, jumlah).']);
            }
            $lines[] = ['to_branch_id' => (int) $line['to_branch_id'], 'spare_part_id' => (int) $line['spare_part_id'], 'quantity' => (int) $line['quantity']];
        }

        $transfers = $service->send($lines, $data['note'] ?? null, $request->user(), $data['batch_token']);

        return $this->toWorkspace('transfer-stok')
            ->with('status', 'Transfer dikirim ke '.$transfers->count().' cabang. Stok cabang ini sudah dikurangi; menunggu cabang tujuan klik Terima.');
    }

    public function receive(Request $request, int $transfer, StockTransferService $service): RedirectResponse
    {
        $service->receive($transfer, $request->user());

        return $this->toWorkspace('transfer-stok')->with('status', 'Transfer diterima. Stok cabang ini sudah ditambah.');
    }

    public function cancel(Request $request, int $transfer, StockTransferService $service): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:'.StockTransfer::NOTE_MAX]]);
        $service->cancel($transfer, $data['cancel_reason'], $request->user());

        return $this->toWorkspace('transfer-stok')->with('status', 'Transfer dibatalkan. Stok kembali ke cabang ini.');
    }
}
