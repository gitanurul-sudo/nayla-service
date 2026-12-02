<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Queries\CustomersByPhone;
use App\Modules\Orders\Enums\DeviceAccessMethod;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Queries\ActiveServiceCategories;
use App\Modules\Orders\Queries\CustomerServiceHistory;
use App\Modules\Orders\Queries\CustomerServiceSummary;
use App\Modules\Orders\Queries\WarrantySourceLookup;
use App\Modules\Orders\Requests\StoreOrderRequest;
use App\Modules\Orders\Services\OrderIntakeService;
use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Form penerimaan pesanan (spec 3.2 §2.1, slice 3.2.4). Khusus Admin.
 *
 * Langkah 1 (GET ?wa=): semua profil dengan nomor kanonik itu + ringkasan cabang ini.
 * Langkah 2 (GET ?wa=&customer= atau &baru=1): 10 riwayat + form perangkat.
 * Tanpa auto-link: Admin wajib memilih profil (AC-06).
 */
class OrderIntakeController extends Controller
{
    public function create(
        Request $request,
        CustomersByPhone $customersByPhone,
        CustomerServiceSummary $summary,
        CustomerServiceHistory $history,
        ActiveServiceCategories $categories,
        WarrantySourceLookup $sources,
    ): View {
        $rawPhone = mb_substr(trim((string) $request->query('wa', old('lookup_phone', ''))), 0, 20);
        $phone = $rawPhone !== '' ? WhatsAppNumber::normalize($rawPhone) : null;

        $candidates = $phone !== null ? $customersByPhone->find($phone) : collect();
        $selected = null;

        $selectedId = $request->query('customer', old('customer_id'));
        if ($phone !== null && $selectedId !== null) {
            // Profil terpilih wajib salah satu kandidat nomor itu.
            $selected = $candidates->firstWhere('id', (int) $selectedId);
        }

        $isNew = $phone !== null && $selected === null && ($request->boolean('baru') || old('new_customer_phone') !== null);

        // Slice 7B/9B: klaim garansi dari nota asal (pelanggan sama, Selesai) — boleh nota cabang lain
        // (OD-09 3a), dicari lewat id atau nomor nota. Item klaim dipilih di partial modul Warranties.
        $warrantyOfId = (int) $request->query('garansi', old('warranty_of_order_id', 0));
        $warrantyNumber = trim((string) $request->query('garansi_nota', ''));
        $warrantyOf = null;
        if ($selected !== null && $warrantyOfId > 0) {
            $warrantyOf = $sources->byId($warrantyOfId, (int) $selected->id);
        } elseif ($selected !== null && $warrantyNumber !== '') {
            $warrantyOf = $sources->byNumber($warrantyNumber, (int) $selected->id);
        }

        return view('admin.pesanan.create', [
            'rawPhone' => $rawPhone,
            'phone' => $phone,
            'phoneInvalid' => $rawPhone !== '' && $phone === null,
            'candidates' => $candidates,
            'summaries' => $summary->forCustomers($candidates->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'selected' => $selected,
            'history' => $selected ? $history->latest((int) $selected->id) : collect(),
            'isNew' => $isNew,
            'showForm' => $selected !== null || $isNew,
            'categories' => $categories->all(),
            'serviceModes' => ServiceMode::cases(),
            'priorities' => Priority::cases(),
            'accessMethods' => DeviceAccessMethod::cases(),
            'submissionToken' => old('submission_token', (string) Str::uuid()),
            'warrantyOf' => $warrantyOf,
            'warrantyNumber' => $warrantyNumber,
            'warrantyNotFound' => $warrantyNumber !== '' && $warrantyOf === null,
        ]);
    }

    public function store(Request $request, OrderIntakeService $intake): RedirectResponse
    {
        // Submit ulang token yang sudah tersimpan → langsung ke pesanan itu, SEBELUM
        // validasi (mis. H3 akan menolak karena profil barunya sudah ada) (§16.15, AC-41).
        $token = strtolower((string) $request->input('submission_token'));
        if (Str::isUuid($token) && ($existing = Order::query()->where('submission_token', $token)->first())) {
            return redirect()
                ->route('admin.pesanan.show', $existing)
                ->with('status', "Pesanan {$existing->order_number} sudah tersimpan sebelumnya; tidak dibuat ulang.");
        }

        /** @var StoreOrderRequest $request */
        $request = app(StoreOrderRequest::class); // validasi berjalan di sini

        [$order, $created] = $intake->intake($request->intakeData(), $request->photos(), $request->user());

        return redirect()
            ->route('admin.pesanan.show', $order)
            ->with('status', $created
                ? "Pesanan {$order->order_number} berhasil disimpan."
                : "Pesanan {$order->order_number} sudah tersimpan sebelumnya; tidak dibuat ulang.");
    }
}
