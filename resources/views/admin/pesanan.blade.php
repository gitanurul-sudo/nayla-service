{{-- Daftar pesanan dari database, hanya cabang login (Fase 3.2.5). Menggantikan halaman dummy. --}}
@extends('admin.pesanan.layout')

@section('title', 'Pesanan')
@section('heading', 'Pesanan')

@section('content')

    <section class="customers-heading customers-heading-row">
        <div>
            <p class="eyebrow">PESANAN SERVIS · CABANG INI</p>
            <h2>Daftar Pesanan</h2>
            <p class="customers-description">{{ $total }} pesanan tercatat di cabang Anda.</p>
        </div>

        <a href="{{ route('admin.pesanan.create') }}" class="customer-btn primary">
            <i data-lucide="plus"></i>
            <span>Tambah pesanan</span>
        </a>
    </section>

    {{-- Slice 5B: pesanan menunggu cek / kerusakan tambahan; data dari modul Repairs. --}}
    @include('repairs.admin-attention')

    <section class="customers-card">
        <div class="customers-toolbar">
            <form method="GET" action="{{ route('admin.pesanan') }}" class="lookup-form" role="search">
                <div class="form-field">
                    <label for="q">Cari nomor nota, model, nama, atau nomor HP</label>
                    <input type="search" id="q" name="q" maxlength="100" value="{{ $keyword }}">
                </div>
                <div class="form-field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">Semua status ({{ $total }})</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}" @selected($status === $option)>
                                {{ $option->label() }} ({{ $counts[$option->value] ?? 0 }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="kategori">Kategori</label>
                    <select id="kategori" name="kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $option)
                            <option value="{{ $option['id'] }}" @selected($category === $option['id'])>
                                {{ $option['name'] }}{{ $option['is_active'] ? '' : ' (nonaktif)' }}
                            </option>
                        @endforeach
                        <option value="{{ \App\Modules\Orders\Models\Order::CATEGORY_NONE }}" @selected($category === \App\Modules\Orders\Models\Order::CATEGORY_NONE)>Tanpa kategori</option>
                    </select>
                </div>
                <button type="submit" class="customer-btn">Terapkan</button>
            </form>
        </div>

        @if ($orders->isEmpty())
            <div class="customers-empty">
                <p>{{ $keyword !== '' || $status || $category !== null ? 'Tidak ada pesanan yang cocok.' : 'Belum ada pesanan di cabang ini.' }}</p>
            </div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Diterima</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Perangkat</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td><a href="{{ route('admin.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td>{{ $order->created_at->copy()->setTimezone(config('orders.number_timezone'))->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                <td>{{ $order->customer->name }}<br><small>{{ $order->customer->displayPhone() }}</small></td>
                                <td>{{ $order->device_brand }} {{ $order->device_model }}
                                    @if ($order->serviceCategory)<br><small>{{ $order->serviceCategory->name }}</small>@endif
                                </td>
                                <td>{{ $order->priority->label() }}</td>
                                <td>{{ $order->service_status->label() }}</td>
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
