{{-- Daftar pesanan dari database, hanya cabang login (Fase 3.2.5). Menggantikan halaman dummy. --}}
@extends('admin.pesanan.layout')

@section('title', 'Pesanan')
@section('heading', 'Pesanan')

@section('content')

    @php
        $categoryNone = \App\Modules\Orders\Models\Order::CATEGORY_NONE;
        // Query lain ikut dibawa saat ganti chip status / periode / urutan.
        $sortQuery = $sort === 'terbaru' && ! $status?->isTerminal() ? ['urut' => 'terbaru'] : [];
        $carry = array_filter(['q' => $keyword !== '' ? $keyword : null, 'kategori' => $category]) + $period->query() + $sortQuery;
        $periodCarry = array_filter(['q' => $keyword !== '' ? $keyword : null, 'kategori' => $category, 'status' => $status?->value]) + $sortQuery;
        $sortCarry = array_filter(['q' => $keyword !== '' ? $keyword : null, 'kategori' => $category, 'status' => $status?->value]) + $period->query();
        $filtered = $keyword !== '' || $status || $category !== null || ! $period->isAll();
        $tz = config('orders.number_timezone');
        $now = now($tz);
        $queueNo = $orders->firstItem() ?? 1;
    @endphp

    <section class="page-head">
        <p><strong>{{ $total }}</strong> pesanan {{ $period->isAll() ? 'tercatat di cabang ini' : 'diterima '.($period->preset === 'hari_ini' ? 'hari ini' : ($period->preset === 'kemarin' ? 'kemarin' : $period->label())) }}</p>
        <a href="{{ route('admin.pesanan.create') }}" class="customer-btn primary">
            <i data-lucide="plus"></i>
            <span>Tambah pesanan</span>
        </a>
    </section>

    {{-- Slice 5B: pesanan menunggu cek / kerusakan tambahan; data dari modul Repairs. --}}
    @include('repairs.admin-attention')

    {{-- Filter tanggal diterima (CR-UJI-15). Bawaan semua tanggal agar pesanan lama yang belum selesai tetap terlihat. --}}
    <section class="period-bar" aria-label="Filter tanggal diterima" data-order-period>
        <nav class="period-tabs" aria-label="Pilih tanggal">
            @foreach (\App\Modules\Orders\Queries\OrderDateFilter::PRESETS as $key => $label)
                <a href="{{ route('admin.pesanan', ($key === 'semua' ? [] : ['periode' => $key]) + $periodCarry) }}"
                   @class(['period-tab', 'is-active' => $period->preset === $key])
                   @if ($period->preset === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.pesanan') }}" @class(['period-range', 'is-active' => $period->preset === 'rentang'])>
            <input type="hidden" name="periode" value="rentang">
            @foreach ($periodCarry as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label class="sr-only" for="dari">Dari tanggal</label>
            <input type="date" id="dari" name="dari" value="{{ $period->from?->toDateString() ?? $now->toDateString() }}" max="{{ $now->toDateString() }}" required>
            <span class="period-range-sep" aria-hidden="true">–</span>
            <label class="sr-only" for="sampai">Sampai tanggal</label>
            <input type="date" id="sampai" name="sampai" value="{{ $period->to?->toDateString() ?? $now->toDateString() }}" max="{{ $now->toDateString() }}" required>
            <button type="submit" class="period-apply">Terapkan</button>
        </form>
    </section>

    <nav class="status-chips" aria-label="Filter status">
        <a href="{{ route('admin.pesanan', $carry) }}" @class(['status-chip', 'is-active' => ! $status]) @if (! $status) aria-current="true" @endif>
            Semua <span class="chip-count">{{ $total }}</span>
        </a>
        @foreach ($statuses as $option)
            <a href="{{ route('admin.pesanan', ['status' => $option->value] + $carry) }}"
               @class(['status-chip', 'tone-'.$option->tone(), 'is-active' => $status === $option])
               title="{{ $option->label() }}"
               @if ($status === $option) aria-current="true" @endif>
                <span class="chip-dot" aria-hidden="true"></span>{{ $option->shortLabel() }} <span class="chip-count">{{ $counts[$option->value] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    <section class="customers-card">
        <div class="table-toolbar">
            <form method="GET" action="{{ route('admin.pesanan') }}" class="table-toolbar-form toolbar-grow" role="search">
                @if ($status)
                    <input type="hidden" name="status" value="{{ $status->value }}">
                @endif
                @foreach ($period->query() + $sortQuery as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="toolbar-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <label class="sr-only" for="q">Cari nomor nota, model, nama, atau nomor HP</label>
                    <input type="search" id="q" name="q" maxlength="100" value="{{ $keyword }}" placeholder="Cari nota, model, nama, atau nomor HP">
                </div>
                <label class="sr-only" for="kategori">Kategori</label>
                <select id="kategori" name="kategori" class="toolbar-select">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option['id'] }}" @selected($category === $option['id'])>
                            {{ $option['name'] }}{{ $option['is_active'] ? '' : ' (nonaktif)' }}
                        </option>
                    @endforeach
                    <option value="{{ $categoryNone }}" @selected($category === $categoryNone)>Tanpa kategori</option>
                </select>
                <button type="submit" class="period-apply">Terapkan</button>
                @if ($filtered)
                    <a href="{{ route('admin.pesanan') }}" class="toolbar-reset">Reset</a>
                @endif
            </form>
        </div>

        @unless ($status?->isTerminal())
            {{-- Urutan kerja (CR-UJI-15): admin langsung tahu mana yang dikerjakan dulu. --}}
            <div class="order-sort" data-order-sort>
                <nav class="order-sort-tabs" aria-label="Urutkan">
                    <a href="{{ route('admin.pesanan', $sortCarry) }}" @class(['order-sort-tab', 'is-active' => $sort === 'kerja']) @if ($sort === 'kerja') aria-current="true" @endif>Urutan kerja</a>
                    <a href="{{ route('admin.pesanan', ['urut' => 'terbaru'] + $sortCarry) }}" @class(['order-sort-tab', 'is-active' => $sort === 'terbaru']) @if ($sort === 'terbaru') aria-current="true" @endif>Terbaru masuk</a>
                </nav>
                @if ($sort === 'kerja')
                    <p class="order-sort-hint"><i data-lucide="list-ordered" aria-hidden="true"></i>
                        Kerjakan dari atas: <strong>Prioritas Tinggi</strong> → <strong>pelanggan ditunggu</strong> → <strong>paling lama masuk</strong>. Siap Diambil, Selesai dan Batal di bawah.</p>
                @endif
            </div>
        @endunless

        @if ($orders->isEmpty())
            <div class="customers-empty">
                <p>{{ $filtered ? 'Tidak ada pesanan yang cocok.' : 'Belum ada pesanan di cabang ini.' }}</p>
            </div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            @if ($sort === 'kerja')<th scope="col" class="col-queue">#</th>@endif
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Diterima</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">Status &amp; langkah berikutnya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php
                                $received = $order->created_at->copy()->setTimezone($tz);
                                $ageDays = (int) $received->copy()->startOfDay()->diffInDays($now->copy()->startOfDay());
                                $active = ! $order->service_status->isTerminal();
                            @endphp
                            <tr @class(['is-done' => ! $active && $sort === 'kerja'])>
                                @if ($sort === 'kerja')
                                    <td class="col-queue">@if ($active && $order->service_status !== \App\Modules\Orders\Enums\ServiceStatus::SiapDiambil)<span class="queue-no">{{ $queueNo + $loop->index }}</span>@endif</td>
                                @endif
                                <td><a class="cell-link" href="{{ route('admin.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td class="muted">{{ $received->locale('id')->translatedFormat('j M Y, H:i') }}
                                    @if ($active)
                                        <span @class(['cell-sub', 'order-age', 'is-old' => $ageDays >= 3])>{{ $ageDays === 0 ? 'hari ini' : ($ageDays === 1 ? 'kemarin' : 'sudah '.$ageDays.' hari') }}</span>
                                    @endif
                                </td>
                                <td>{{ $order->customer->name }}<span class="cell-sub">{{ $order->customer->displayPhone() }}</span></td>
                                <td>{{ $order->device_brand }} {{ $order->device_model }} @include('partials.waiting-badge', ['order' => $order])
                                    @if ($order->serviceCategory)<span class="cell-sub">{{ $order->serviceCategory->name }}</span>@endif
                                </td>
                                <td>
                                    @if ($order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                                        <span class="pill pill-danger">{{ $order->priority->label() }}</span>
                                    @else
                                        <span class="muted">{{ $order->priority->label() }}</span>
                                    @endif
                                </td>
                                <td><span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
                                    @if ($order->service_status->nextStep())<span class="cell-sub next-step">→ {{ $order->service_status->nextStep() }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="customers-footer">
            <span>
                @if ($orders->total() > 0)
                    Menampilkan {{ $orders->firstItem() }}–{{ $orders->lastItem() }} dari {{ $orders->total() }} pesanan
                @else
                    Menampilkan 0 pesanan
                @endif
            </span>

            @if ($orders->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi halaman pesanan">
                    @if ($orders->onFirstPage())
                        <span class="customer-btn small disabled" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a href="{{ $orders->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>
                    @endif
                    <span class="page-info">Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>
                    @if ($orders->hasMorePages())
                        <a href="{{ $orders->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>
                    @else
                        <span class="customer-btn small disabled" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            @endif
        </div>
    </section>

@endsection
