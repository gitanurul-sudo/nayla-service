{{-- Laporan service per cabang untuk Owner (Slice 12B). Baca saja. --}}
@extends('owner.layout')

@php
    use App\Modules\Orders\Enums\ServiceStatus;
    use App\Modules\Payments\Models\Payment;
    use App\Modules\Reports\Queries\StuckOrders;

    $rp = fn (?int $value) => $value === null ? 'Belum ditentukan' : Payment::rupiah($value);
    $short = fn ($b) => preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $b->name) ?: $b->name;
    $statusPill = fn (ServiceStatus $s) => match ($s) {
        ServiceStatus::Selesai => 'is-success',
        ServiceStatus::Dibatalkan => 'is-muted',
        ServiceStatus::SiapDiambil => 'is-gold',
        ServiceStatus::MenungguPersetujuan => 'is-warning',
        default => '',
    };
    $carry = array_filter(['cabang' => $branch?->code]);
    $tz = 'Asia/Jakarta';
@endphp

@section('title', 'Laporan Service')
@section('heading', 'Laporan Service')

@section('content')

    <header class="owner-head">
        <div>
            <span class="owner-kicker">SEMUA CABANG · BACA SAJA</span>
            <h2>Laporan Service</h2>
            <p>Pesanan servis tiap toko. Pilih toko untuk melihat daftar pesanan dan pesanan yang macet.</p>
        </div>
    </header>

    @include('reports.period-bar', ['route' => 'owner.layanan', 'carry' => $carry])

    {{-- Pilih toko + ringkasan --}}
    <nav class="service-branches" aria-label="Pilih toko">
        @foreach ($rows as $row)
            @php($b = $row['branch'])
            <a href="{{ route('owner.layanan', ['cabang' => $b->code] + $period->query()) }}"
               @class(['service-branch', 'is-active' => $branch?->is($b), 'is-inactive' => ! $b->is_active])
               @if ($branch?->is($b)) aria-current="true" @endif
               data-service-branch="{{ $b->code }}">
                <span class="service-branch-head">
                    <span class="branch-code">{{ $b->code }}</span>
                    <strong>{{ $short($b) }}</strong>
                    @if ($stuckCounts[$b->id] > 0)
                        <span class="pill no-dot is-danger" data-stuck-count>{{ $stuckCounts[$b->id] }} macet</span>
                    @endif
                </span>
                <dl>
                    <div><dt>Masuk</dt><dd>{{ $row['received'] }}</dd></div>
                    <div><dt>Selesai</dt><dd>{{ $row['completed'] }}</dd></div>
                    <div><dt>Proses</dt><dd>{{ $row['active'] }}</dd></div>
                    <div><dt>Omzet</dt><dd>{{ Payment::rupiah($row['revenue']) }}</dd></div>
                </dl>
            </a>
        @endforeach
    </nav>

    @if ($branch)
        {{-- Pesanan macet --}}
        <section class="owner-panel" aria-labelledby="stuck-title" data-stuck-panel>
            <div class="owner-panel-head">
                <h3 id="stuck-title">Pesanan macet · {{ $short($branch) }}</h3>
                <span class="owner-meta">&gt; {{ StuckOrders::IDLE_DAYS }} hari tanpa update · siap diambil &gt; {{ StuckOrders::UNCLAIMED_DAYS }} hari</span>
            </div>
            @if ($stuck->isEmpty())
                <p class="shopping-empty"><i data-lucide="circle-check"></i> Tidak ada pesanan macet.</p>
            @else
                <div class="owner-table-wrap">
                    <table class="owner-table is-text">
                        <thead>
                            <tr>
                                <th scope="col">Nota</th>
                                <th scope="col">Pelanggan · Perangkat</th>
                                <th scope="col">Status</th>
                                <th scope="col">Alasan</th>
                                <th scope="col">Lama</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stuck as $order)
                                <tr data-stuck-order="{{ $order->order_number }}">
                                    <th scope="row"><a href="{{ route('owner.layanan.nota', [$branch, $order->id]) }}">{{ $order->order_number }}</a></th>
                                    <td>{{ $order->customer?->name }}<span class="cell-sub">{{ $order->device_brand }} {{ $order->device_model }}</span></td>
                                    <td><span class="pill no-dot {{ $statusPill($order->service_status) }}">{{ $order->service_status->label() }}</span></td>
                                    <td>{{ $order->stuck_reason === 'belum_diambil' ? 'Belum diambil pelanggan' : 'Status tidak berubah' }}</td>
                                    <td><strong>{{ $order->stuck_days }} hari</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @include('reports.category-breakdown', ['byCategory' => $byCategory, 'variant' => 'owner', 'title' => $short($branch)])

        {{-- Daftar pesanan --}}
        <section class="owner-panel" aria-labelledby="orders-title">
            <div class="owner-panel-head">
                <h3 id="orders-title">Pesanan masuk · {{ $short($branch) }}</h3>
                <span class="owner-meta">{{ $orders->total() }} pesanan · {{ $period->label() }}</span>
            </div>

            <form method="GET" action="{{ route('owner.layanan') }}" class="owner-filters stock-filters service-filters">
                <input type="hidden" name="cabang" value="{{ $branch->code }}">
                @foreach ($period->query() as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label>
                    <span>Status</span>
                    <select name="status">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span>Kategori</span>
                    <select name="kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $option)
                            <option value="{{ $option['id'] }}" @selected($filters['kategori'] === $option['id'])>{{ $option['name'] }}{{ $option['is_active'] ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                        <option value="tanpa" @selected($filters['kategori'] === 'tanpa')>Tanpa kategori</option>
                    </select>
                </label>
                <label class="stock-search">
                    <span>Cari</span>
                    <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nota / nama / HP / tipe HP" maxlength="100">
                </label>
                <button type="submit" class="customer-btn small">Terapkan</button>
            </form>

            <div class="owner-table-wrap">
                <table class="owner-table is-text" data-order-table>
                    <thead>
                        <tr>
                            <th scope="col">Nota</th>
                            <th scope="col">Tanggal masuk</th>
                            <th scope="col">Pelanggan · Perangkat</th>
                            <th scope="col">Teknisi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Tagihan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            @php($bill = $billing[$order->id] ?? null)
                            <tr data-order="{{ $order->order_number }}">
                                <th scope="row"><a href="{{ route('owner.layanan.nota', [$branch, $order->id]) }}">{{ $order->order_number }}</a></th>
                                <td>{{ $order->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                                <td>{{ $order->customer?->name }}<span class="cell-sub">{{ $order->device_brand }} {{ $order->device_model }}@if ($order->serviceCategory) · {{ $order->serviceCategory->name }}@endif</span></td>
                                <td>{{ $order->activeAssignment?->technician?->name ?? '—' }}</td>
                                <td><span class="pill no-dot {{ $statusPill($order->service_status) }}">{{ $order->service_status->label() }}</span></td>
                                <td>
                                    {{ $rp($bill['total'] ?? null) }}
                                    @if ($bill)<span class="cell-sub">{{ $bill['status']->label() }}</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="table-empty">Tidak ada pesanan pada periode dan filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($orders->hasPages())
                <nav class="owner-pagination" aria-label="Navigasi pesanan">
                    <span>Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>
                    <span class="owner-actions">
                        @unless ($orders->onFirstPage())<a href="{{ $orders->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                        @if ($orders->hasMorePages())<a href="{{ $orders->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                    </span>
                </nav>
            @endif
        </section>
    @endif

@endsection
