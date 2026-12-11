{{-- Bar filter tanggal (CR-UJI-15/18): tab preset + rentang tanggal. Dipakai Admin (pesanan) & Teknisi.
     Param: $period (OrderDateFilter), $route (nama route), $carry (query lain yang ikut dibawa),
     $presets (opsional, subset key OrderDateFilter::PRESETS), $default (preset tanpa param), $attr (atribut data). --}}
@php
    $carry = $carry ?? [];
    $all = \App\Modules\Orders\Queries\OrderDateFilter::PRESETS;
    $presets = $presets ?? array_keys($all);
    $default = $default ?? 'semua';
    $today = now(\App\Modules\Orders\Queries\OrderDateFilter::timezone())->toDateString();
@endphp
<section class="period-bar date-filter-bar" aria-label="Filter tanggal" {{ $attr ?? 'data-date-filter' }}>
    <nav class="period-tabs" aria-label="Pilih tanggal">
        @foreach ($presets as $key)
            <a href="{{ route($route, ($key === $default ? [] : ['periode' => $key]) + $carry) }}"
               @class(['period-tab', 'is-active' => $period->preset === $key])
               @if ($period->preset === $key) aria-current="true" @endif>{{ $all[$key] }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route($route) }}" @class(['period-range', 'is-active' => $period->preset === 'rentang'])>
        <input type="hidden" name="periode" value="rentang">
        @foreach ($carry as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label class="sr-only" for="dari">Dari tanggal</label>
        <input type="date" id="dari" name="dari" value="{{ $period->from?->toDateString() ?? $today }}" max="{{ $today }}" required>
        <span class="period-range-sep" aria-hidden="true">–</span>
        <label class="sr-only" for="sampai">Sampai tanggal</label>
        <input type="date" id="sampai" name="sampai" value="{{ $period->to?->toDateString() ?? $today }}" max="{{ $today }}" required>
        <button type="submit" class="period-apply">Terapkan</button>
    </form>
</section>
