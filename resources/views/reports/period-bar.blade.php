{{-- Bar filter periode (FR-ADM-DSH-01, FR-ADM-REP-01). Param: $period, $route, $carry (query lain yang ikut dibawa). --}}
@php($carry = $carry ?? [])
<section class="period-bar" aria-label="Filter periode">
    <nav class="period-tabs" aria-label="Pilih periode">
        @foreach (\App\Modules\Reports\Support\ReportPeriod::PRESETS as $key => $label)
            @continue($key === 'rentang')
            <a href="{{ route($route, ['periode' => $key] + $carry) }}"
               @class(['period-tab', 'is-active' => $period->preset === $key])
               @if ($period->preset === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route($route) }}" @class(['period-range', 'is-active' => $period->preset === 'rentang'])>
        <input type="hidden" name="periode" value="rentang">
        @foreach ($carry as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <i data-lucide="calendar-range" class="period-range-icon" aria-hidden="true"></i>
        <label class="sr-only" for="dari">Dari tanggal</label>
        <input type="date" id="dari" name="dari" value="{{ $period->from->toDateString() }}" required>
        <span class="period-range-sep" aria-hidden="true">–</span>
        <label class="sr-only" for="sampai">Sampai tanggal</label>
        <input type="date" id="sampai" name="sampai" value="{{ $period->to->toDateString() }}" required>
        <button type="submit" class="period-apply">Terapkan</button>
    </form>
</section>
