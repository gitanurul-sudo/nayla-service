@extends('admin.pesanan.layout')

@php($tz = config('orders.number_timezone'))

@section('title', 'Review Diagnosis')
@section('heading', 'Diagnosis')

@section('content')

    <section class="page-head">
        <p><strong>{{ $diagnoses->total() }}</strong> diagnosis menunggu review · terlama di atas</p>
    </section>

    <section class="customers-card">
        @if ($diagnoses->isEmpty())
            <div class="customers-empty">
                <p>Tidak ada diagnosis yang menunggu review.</p>
            </div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">Nomor Nota</th><th scope="col">Perangkat</th><th scope="col">Prioritas</th><th scope="col">Dikirim</th><th scope="col">Oleh</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @foreach ($diagnoses as $diagnosis)
                            @php($sent = $diagnosis->submitted_at?->copy()->setTimezone($tz)->locale('id'))
                            <tr>
                                <td><a class="cell-link" href="{{ route('admin.diagnosis.show', $diagnosis->order) }}">{{ $diagnosis->order->order_number }}</a></td>
                                <td>{{ $diagnosis->order->device_brand }} {{ $diagnosis->order->device_model }}</td>
                                <td>
                                    @if ($diagnosis->order->priority === \App\Modules\Orders\Enums\Priority::Tinggi)
                                        <span class="pill pill-danger">{{ $diagnosis->order->priority->label() }}</span>
                                    @else
                                        <span class="muted">{{ $diagnosis->order->priority->label() }}</span>
                                    @endif
                                </td>
                                <td>{{ $sent?->translatedFormat('j M Y, H:i') }}<span class="cell-sub">{{ $sent?->diffForHumans() }}</span></td>
                                <td>{{ $diagnosis->latestVersion?->editor?->name ?? '—' }}</td>
                                <td class="cell-action"><a href="{{ route('admin.diagnosis.show', $diagnosis->order) }}" class="customer-btn small">Review</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($diagnoses->hasPages())
                <nav class="customer-pagination" style="margin:12px 16px">{{ $diagnoses->links() }}</nav>
            @endif
        @endif
    </section>

@endsection
