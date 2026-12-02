<?php

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use App\Support\Audit\AuditActions;
use App\Support\Audit\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Halaman baca audit log untuk Admin (follow-up keamanan; TS-3, §16.12).
 *
 * - HANYA cabang Admin yang login: AuditLog tidak memakai scope cabang (branch_id nullable),
 *   jadi difilter eksplisit di sini.
 * - Baca saja; audit log append-only.
 * - Isi rahasia tidak pernah ada di audit log (hanya aksi + id objek), jadi aman ditampilkan.
 */
class AuditLogController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'jenis' => ['nullable', 'string', 'max:30'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tz = config('orders.number_timezone');
        $group = AuditActions::isGroup($filters['jenis'] ?? null) ? $filters['jenis'] : null;

        $logs = AuditLog::query()
            ->where('branch_id', $request->user()->branch_id)
            ->when($group, fn ($q) => $q->where('action', 'like', $group.'.%'))
            ->when($filters['dari'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', Carbon::parse($date, $tz)->startOfDay()->utc()))
            ->when($filters['sampai'] ?? null, fn ($q, $date) => $q->where('created_at', '<=', Carbon::parse($date, $tz)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $items = collect($logs->items());
        $users = User::query()->whereIn('id', $items->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $orders = Order::query()
            ->whereIn('id', $items->where('subject_type', 'order')->pluck('subject_id')->unique())
            ->pluck('order_number', 'id');

        return view('admin.audit-log', [
            'logs' => $logs,
            'users' => $users,
            'orders' => $orders,
            'groups' => AuditActions::GROUPS,
            'filters' => ['jenis' => $group, 'dari' => $filters['dari'] ?? null, 'sampai' => $filters['sampai'] ?? null],
        ]);
    }
}
