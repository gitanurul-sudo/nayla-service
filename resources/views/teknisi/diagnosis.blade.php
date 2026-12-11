@extends('teknisi.layout', ['navSection' => 'diagnosis'])

@php
    use App\Modules\Diagnosis\Enums\DiagnosisStatus;
    use App\Modules\Orders\Enums\Priority;
@endphp

@section('title', 'Diagnosis')
@section('heading', 'Diagnosis')

@section('content')

    <section class="page-head">
        <p><strong>{{ $orders->count() }}</strong> pesanan dalam pemeriksaan di akun ini{{ $period->isAll() ? '' : ' · diterima '.$period->phrase() }} · Prioritas Tinggi di atas</p>
    </section>

    @include('partials.date-filter-bar', ['period' => $period, 'route' => 'teknisi.diagnosis'])

    <section class="customers-card">
        @if ($orders->isEmpty())
            <div class="customers-empty"><p>{{ $period->isAll() ? 'Belum ada pesanan yang perlu didiagnosis.' : 'Tidak ada pesanan yang diterima '.$period->phrase().'.' }}</p></div>
        @else
            <div class="history-table-wrap tech-queue-wrap">
                <table class="history-table tech-queue">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Nota</th>
                            <th scope="col">Perangkat &amp; keluhan</th>
                            <th scope="col">Prioritas</th>
                            <th scope="col">Status diagnosis</th>
                            <th scope="col" class="col-action"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php($status = $diagnoses->get($order->id)?->status ?? DiagnosisStatus::BelumDimulai)
                            <tr @class(['is-high' => $order->priority === Priority::Tinggi]) data-row-link="{{ route('teknisi.diagnosis.show', $order) }}">
                                <td data-label="Nota"><a class="cell-link" href="{{ route('teknisi.diagnosis.show', $order) }}">{{ $order->order_number }}</a></td>
                                <td data-label="Perangkat">
                                    <strong class="cell-strong">{{ $order->device_brand }} {{ $order->device_model }}</strong> @include('partials.waiting-badge', ['order' => $order])
                                    @if (filled($order->complaint))<span class="cell-sub">{{ \Illuminate\Support\Str::limit($order->complaint, 80) }}</span>@endif
                                </td>
                                <td data-label="Prioritas">
                                    @if ($order->priority === Priority::Tinggi)
                                        <span class="pill pill-danger">{{ $order->priority->label() }}</span>
                                    @else
                                        <span class="muted">{{ $order->priority->label() }}</span>
                                    @endif
                                </td>
                                <td data-label="Diagnosis"><span class="pill pill-{{ $status->tone() }}">{{ $status->label() }}</span></td>
                                <td class="col-action"><a href="{{ route('teknisi.diagnosis.show', $order) }}" class="customer-btn small">{{ $status === DiagnosisStatus::BelumDimulai ? 'Mulai' : 'Buka' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

@endsection

@push('scripts')
<script @nonce>
    document.addEventListener('click', (event) => {
        const row = event.target.closest('[data-row-link]');
        if (!row || event.target.closest('a, button')) return;
        window.location.href = row.dataset.rowLink;
    });
</script>
@endpush
