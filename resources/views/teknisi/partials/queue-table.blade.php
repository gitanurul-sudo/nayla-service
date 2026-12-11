{{-- Antrean akun Teknisi (AC-15; CR-UJI-17). Tanpa data pelanggan di daftar.
     Baris tabel di layar lebar, jadi kartu di layar sempit. Seluruh baris bisa diklik. --}}
@php
    use App\Modules\Orders\Enums\Priority;
    use App\Modules\Orders\Enums\ServiceStatus;

    $tz = config('orders.number_timezone');
    $now = now($tz);
    $numbered = $numbered ?? true;
@endphp
<div class="history-table-wrap tech-queue-wrap">
    <table class="history-table tech-queue" data-tech-queue>
        <thead>
            <tr>
                @if ($numbered)<th scope="col" class="col-queue">#</th>@endif
                <th scope="col">Nomor Nota</th>
                <th scope="col">Perangkat &amp; keluhan</th>
                <th scope="col">Prioritas</th>
                <th scope="col">Status &amp; langkah berikutnya</th>
                <th scope="col">Diterima</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($orders as $order)
                @php
                    $received = $order->created_at->copy()->setTimezone($tz);
                    $ageDays = (int) $received->copy()->startOfDay()->diffInDays($now->copy()->startOfDay());
                    $waitingApproval = $order->service_status === ServiceStatus::MenungguPersetujuan;
                    $awaiting = in_array($order->id, $awaitingCheck ?? [], true);
                @endphp
                <tr @class(['is-high' => $order->priority === Priority::Tinggi, 'is-paused' => $waitingApproval]) data-row-link="{{ route('teknisi.pesanan.show', $order) }}">
                    @if ($numbered)
                        <td class="col-queue" data-label="#">@unless ($waitingApproval)<span class="queue-no">{{ $loop->iteration }}</span>@endunless</td>
                    @endif
                    <td data-label="Nota"><a class="cell-link" href="{{ route('teknisi.pesanan.show', $order) }}">{{ $order->order_number }}</a></td>
                    <td data-label="Perangkat">
                        <strong class="cell-strong">{{ $order->device_brand }} {{ $order->device_model }}</strong> @include('partials.waiting-badge', ['order' => $order])
                        <span class="cell-sub">{{ \Illuminate\Support\Str::limit($order->complaint, 80) }}</span>
                    </td>
                    <td data-label="Prioritas" @class(['prio-normal' => $order->priority !== Priority::Tinggi])>
                        @if ($order->priority === Priority::Tinggi)
                            <span class="pill pill-danger">{{ $order->priority->label() }}</span>
                        @else
                            <span class="muted">{{ $order->priority->label() }}</span>
                        @endif
                    </td>
                    <td data-label="Status">
                        <span class="pill pill-{{ $order->service_status->tone() }}">{{ $order->service_status->label() }}</span>
                        @if ($awaiting)
                            <span class="cell-sub next-step" data-awaiting-check>Sudah ditandai selesai · menunggu cek Admin</span>
                        @elseif ($order->service_status === ServiceStatus::SiapDiambil)
                            <span class="cell-sub next-step">✓ Sudah selesai · menunggu pelanggan ambil</span>
                        @elseif ($order->service_status->technicianStep())
                            <span @class(['cell-sub', 'next-step', 'is-paused' => $waitingApproval])>→ {{ $order->service_status->technicianStep() }}</span>
                        @endif
                    </td>
                    <td data-label="Diterima" class="muted">{{ $received->locale('id')->translatedFormat('j M, H:i') }}
                        <span @class(['cell-sub', 'order-age', 'is-old' => $ageDays >= 3])>{{ $ageDays === 0 ? 'hari ini' : ($ageDays === 1 ? 'kemarin' : 'sudah '.$ageDays.' hari') }}</span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@once
    <script @nonce>
        // Klik di mana saja pada baris → buka detail (tautan & tombol tetap jalan biasa).
        document.addEventListener('click', (event) => {
            const row = event.target.closest('[data-row-link]');
            if (!row || event.target.closest('a, button, input, select, textarea')) return;
            if (window.getSelection && String(window.getSelection()).length) return;
            window.location.href = row.dataset.rowLink;
        });
    </script>
@endonce
