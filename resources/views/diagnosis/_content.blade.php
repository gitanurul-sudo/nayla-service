{{-- Isi satu versi diagnosis, baca saja. --}}
<dl class="customer-detail">
    <div class="wide"><dt>Temuan</dt><dd>{{ $version->findings ?? '—' }}</dd></div>
    <div class="wide"><dt>Tindakan / rekomendasi</dt><dd>{{ $version->recommendation ?? '—' }}</dd></div>
    <div><dt>Estimasi biaya</dt><dd>{{ $version->estimated_total !== null ? 'Rp '.number_format($version->estimated_total, 0, ',', '.') : '—' }}</dd></div>
    <div><dt>Estimasi durasi</dt><dd>{{ $version->estimated_duration ?? '—' }}</dd></div>
    <div class="wide">
        <dt>Sparepart</dt>
        <dd>
            @forelse ($version->partNeeds as $need)
                <span>{{ $need->label() }} × {{ $need->quantity }}</span>
                @if ($need->isManual())
                    <small>(belum ada di katalog)</small>
                @endif
                @unless ($loop->last)
                    ·
                @endunless
            @empty
                —
            @endforelse
        </dd>
    </div>
</dl>
