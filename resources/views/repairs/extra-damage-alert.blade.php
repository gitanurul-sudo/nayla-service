@if ($extraDamage)
    <div class="customer-alert" role="alert" data-extra-damage>
        <strong>Teknisi melaporkan kerusakan tambahan:</strong> {{ $extraDamage->note }}
        <br><small>Kirim penawaran revisi di bawah. Status pesanan menjadi Menunggu Persetujuan sampai pelanggan menjawab.</small>
    </div>
@endif
