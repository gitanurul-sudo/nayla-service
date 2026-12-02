<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\ServiceCategory;
use App\Modules\Orders\Services\StatusTransitionService;
use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;
use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Daftar dan detail pesanan servis dari database (SRS §5.2; slice 3.2.5).
 * Semua query lewat Order (BelongsToBranch): hanya cabang login; cabang lain → 404.
 * Tidak ada route edit/update biasa (G12): koreksi lewat OrderCorrectionController.
 */
class OrderController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $keyword = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $status = ServiceStatus::tryFrom((string) $request->query('status', ''));

        $orders = Order::query()
            ->with(['customer:id,name,phone', 'serviceCategory:id,name'])
            ->when($status, fn (Builder $query) => $query->where('service_status', $status))
            ->when($keyword !== '', fn (Builder $query) => $this->search($query, $keyword))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = Order::query()
            ->selectRaw('service_status, COUNT(*) AS total')
            ->groupBy('service_status')
            ->pluck('total', 'service_status')
            ->map(fn ($total) => (int) $total);

        return view('admin.pesanan', [
            'orders' => $orders,
            'keyword' => $keyword,
            'status' => $status,
            'statuses' => ServiceStatus::cases(),
            'counts' => $counts,
            'total' => $counts->sum(),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'customer:id,name,phone',
            'serviceCategory:id,name',
            'receiver:id,name',
            'deviceAccess:id,order_id,method,cleared_at',
            'photos' => fn ($query) => $query->where('stage', PhotoStage::Penerimaan)->orderByDesc('is_initial')->orderBy('id'),
            'photos.uploader:id,name',
            'statusHistories' => fn ($query) => $query->latest('created_at')->latest('id'),
            'statusHistories.changer:id,name',
            'priorityChanges' => fn ($query) => $query->latest('created_at')->latest('id'),
            'priorityChanges.changer:id,name',
            'corrections' => fn ($query) => $query->latest('created_at')->latest('id'),
            'corrections.corrector:id,name',
            'assignments' => fn ($query) => $query->latest('started_at')->latest('id'),
            'assignments.technician:id,name',
        ]);

        // Nilai akses TIDAK dimuat di sini; hanya penanda ada/tidaknya (G1, AC-50).
        $hasSecret = $order->deviceAccess !== null
            && $order->deviceAccess->cleared_at === null
            && $order->deviceAccess()->whereNotNull('secret')->exists();

        $categoryNames = ServiceCategory::query()
            ->whereIn('id', $order->corrections->where('field', 'service_category_id')->flatMap(fn ($c) => [$c->old_value, $c->new_value])->filter()->unique())
            ->pluck('name', 'id');

        return view('admin.pesanan.show', [
            'order' => $order,
            'hasSecret' => $hasSecret && ! $order->service_status->isTerminal(),
            'categoryNames' => $categoryNames,
            'activeAssignment' => $order->assignments->firstWhere('ended_at', null),
            // Teknisi aktif cabang pesanan saja (AC-14).
            'technicians' => $order->service_status->isTerminal() ? collect() : User::query()
                ->where('role', Role::Teknisi)
                ->where('is_active', true)
                ->where('branch_id', $order->branch_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'nextStatuses' => StatusTransitionService::nextStatuses($order->service_status),
            'priorities' => Priority::cases(),
        ]);
    }

    /**
     * @param  Builder<Order>  $query
     */
    private function search(Builder $query, string $keyword): void
    {
        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $digits = WhatsAppNumber::searchDigits($keyword);

        $query->where(function (Builder $q) use ($like, $digits) {
            $q->where('order_number', 'like', $like)
                ->orWhere('device_model', 'like', $like)
                ->orWhereHas('customer', function (Builder $customer) use ($like, $digits) {
                    $customer->where('name', 'like', $like);

                    if ($digits !== '') {
                        $customer->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
        });
    }
}
