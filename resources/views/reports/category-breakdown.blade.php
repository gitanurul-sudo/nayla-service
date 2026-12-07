{{--
    Rekap per kategori layanan (FinanceReport::byCategory).
    Dipakai Laporan admin ($variant = 'admin') dan Laporan Service owner ($variant = 'owner').
--}}
@php
    $owner = ($variant ?? 'admin') === 'owner';
    $money = fn (int $v) => ($v < 0 ? '−' : '').'Rp '.number_format(abs($v), 0, ',', '.');
    $totals = [
        'received' => array_sum(array_column($byCategory, 'received')),
        'completed' => array_sum(array_column($byCategory, 'completed')),
        'revenue' => array_sum(array_column($byCategory, 'revenue')),
        'profit' => array_sum(array_column($byCategory, 'profit')),
    ];
    $hint = 'masuk = diterima dalam periode · omzet & laba = pesanan Selesai';
@endphp
<section @class(['owner-panel' => $owner, 'customers-card' => ! $owner]) id="per-kategori" aria-labelledby="per-kategori-title">
    @if ($owner)
        <div class="owner-panel-head">
            <h3 id="per-kategori-title">Per kategori layanan{{ isset($title) ? ' · '.$title : '' }}</h3>
            <span class="owner-meta">{{ $hint }}</span>
        </div>
    @else
        <div class="table-toolbar">
            <p class="table-toolbar-title" id="per-kategori-title">Per Kategori Layanan</p>
            <span class="section-caption-meta">{{ $hint }}</span>
        </div>
    @endif

    @if ($byCategory === [])
        @if ($owner)
            <p class="shopping-empty">Belum ada pesanan pada periode ini.</p>
        @else
            <div class="customers-empty"><p>Belum ada pesanan pada periode ini.</p></div>
        @endif
    @else
        <div @class(['owner-table-wrap' => $owner, 'history-table-wrap' => ! $owner]) @unless ($owner) style="padding: 0 16px" @endunless>
            <table @class(['owner-table' => $owner, 'history-table category-table' => ! $owner]) data-category-breakdown>
                <thead>
                    <tr>
                        <th scope="col">Kategori</th>
                        <th scope="col" class="num">Masuk</th>
                        <th scope="col" class="num">Selesai</th>
                        <th scope="col" class="num">Omzet</th>
                        <th scope="col" class="num">Laba Kotor</th>
                        <th scope="col" class="num">Porsi Laba</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($byCategory as $line)
                        <tr data-category="{{ $line['id'] ?? 'tanpa' }}">
                            <th scope="row">@if ($line['id'] === null)<em>{{ $line['name'] }}</em>@else{{ $line['name'] }}@endif</th>
                            <td class="num">{{ $line['received'] }}</td>
                            <td class="num">{{ $line['completed'] }}</td>
                            <td class="num">{{ $money($line['revenue']) }}</td>
                            <td class="num">{{ $money($line['profit']) }}</td>
                            <td class="num">{{ $totals['profit'] > 0 && $line['profit'] > 0 ? round($line['profit'] / $totals['profit'] * 100).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Total</th>
                        <td class="num">{{ $totals['received'] }}</td>
                        <td class="num">{{ $totals['completed'] }}</td>
                        <td class="num">{{ $money($totals['revenue']) }}</td>
                        <td class="num">{{ $money($totals['profit']) }}</td>
                        <td class="num"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
