{{-- Tanda pelanggan menunggu di toko (mode layanan Ditunggu): teknisi bisa mendahulukan. --}}
@if ($order->service_mode === \App\Modules\Orders\Enums\ServiceMode::Ditunggu)
    <span class="pill pill-warning waiting-badge" title="Pelanggan menunggu di toko" data-waiting>Ditunggu</span>
@endif
