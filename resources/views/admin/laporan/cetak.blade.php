{{-- Halaman cetak laporan (OD-25): Ctrl+P / tombol Cetak → Simpan sebagai PDF. Tanpa package. --}}
@php
    $rp = fn (int $v) => ($v < 0 ? '−' : '').'Rp '.number_format(abs($v), 0, ',', '.');
    $tz = config('orders.number_timezone');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Laporan {{ $period->label() }} | Nayla Service</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px; font: 13px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color: #1a1a1a; background: #fff; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1a1a1a; padding-bottom: 12px; margin-bottom: 20px; }
        h1 { margin: 0; font-size: 20px; }
        .muted { color: #666; }
        .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 20px; }
        .summary div { border: 1px solid #ccc; border-radius: 6px; padding: 10px; }
        .summary span { display: block; font-size: 10px; letter-spacing: .08em; color: #666; }
        .summary strong { font-size: 15px; }
        h2 { font-size: 14px; margin: 20px 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #444; border-bottom: 1px solid #1a1a1a; }
        .num { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 1px solid #1a1a1a; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button { padding: 8px 16px; font: inherit; cursor: pointer; }
        @media print { body { padding: 0; } .toolbar { display: none; } tr { break-inside: avoid; } }
    </style>
    @vite('resources/js/csp-actions.js')
</head>
<body>
    <div class="toolbar">
        <button type="button" data-print>Cetak / Simpan PDF</button>
    </div>

    <header>
        <div>
            <h1>Laporan Keuangan — Nayla Service</h1>
            <div class="muted">{{ $branch ?? 'Cabang' }} · Periode {{ $period->label() }}</div>
        </div>
        <div class="muted" style="text-align:right">Dicetak {{ $printedAt->locale('id')->translatedFormat('j M Y, H:i') }}</div>
    </header>

    <h2>Pemasukan Kas (per tanggal bayar, termasuk DP)</h2>
    <div class="summary">
        <div><span>BRUTO</span><strong>{{ $rp($summary['cash']['gross']) }}</strong></div>
        <div><span>REFUND</span><strong>{{ $rp($summary['cash']['refund']) }}</strong></div>
        <div><span>BERSIH</span><strong data-print="cash-net">{{ $rp($summary['cash']['net']) }}</strong></div>
        <div><span>JUMLAH PEMBAYARAN</span><strong>{{ $summary['cash']['count'] }}</strong></div>
    </div>

    <h2>Laba Kotor (pesanan Selesai; tanpa gaji &amp; biaya operasional)</h2>
    <div class="summary">
        <div><span>PESANAN SELESAI</span><strong>{{ $summary['completed'] }}</strong></div>
        <div><span>HARGA SERVIS</span><strong>{{ $rp($summary['revenue']) }}</strong></div>
        <div><span>MODAL SPAREPART</span><strong>{{ $rp($summary['cost']) }}</strong></div>
        <div><span>LABA KOTOR</span><strong data-print="profit">{{ $rp($summary['profit']) }}</strong></div>
    </div>

    <h2>Transaksi Berhasil</h2>
    <table>
        <thead>
            <tr><th>Selesai</th><th>Nota</th><th>Pelanggan</th><th>Perangkat</th><th class="num">Harga</th><th class="num">Modal</th><th class="num">Laba</th></tr>
        </thead>
        <tbody>
            @forelse ($rows->reverse() as $row)
                <tr>
                    <td>{{ $row['completed_at']->setTimezone($tz)->locale('id')->translatedFormat('j M Y') }}</td>
                    <td>{{ $row['order']->order_number }}{{ $row['order']->warranty_of_order_id ? ' (garansi)' : '' }}</td>
                    <td>{{ $row['order']->customer?->name }}</td>
                    <td>{{ $row['order']->device_brand }} {{ $row['order']->device_model }}</td>
                    <td class="num">{{ $rp($row['revenue']) }}</td>
                    <td class="num">{{ $rp($row['cost']) }}{{ $row['cost_unknown'] ? '*' : '' }}</td>
                    <td class="num">{{ $rp($row['profit']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Belum ada pesanan selesai pada periode ini.</td></tr>
            @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot>
                <tr><td colspan="4">Total</td><td class="num">{{ $rp($summary['revenue']) }}</td><td class="num">{{ $rp($summary['cost']) }}</td><td class="num">{{ $rp($summary['profit']) }}</td></tr>
            </tfoot>
        @endif
    </table>
    @if ($summary['cost_unknown'] > 0)
        <p class="muted">* Ada sparepart tanpa harga modal (dihitung Rp 0).</p>
    @endif
</body>
</html>
