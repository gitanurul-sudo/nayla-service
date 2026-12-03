{{-- Cabang (Slice 10B, keputusan 4a): alamat + aktif/nonaktif dengan syarat yang sama seperti artisan. --}}
@extends('owner.layout')

@section('title', 'Cabang')
@section('heading', 'Cabang')

@section('content')

    <header class="owner-head">
        <div>
            <span class="owner-kicker">AKTIVASI TOKO</span>
            <h2>Cabang</h2>
            <p>Toko aktif tampil di form konsultasi dan stafnya bisa masuk. Aktif butuh alamat + Admin aktif; nonaktif butuh tanpa pesanan berjalan &amp; transfer stok.</p>
        </div>
    </header>

    <section class="owner-panel store-list">
        @foreach ($branches as $branch)
            @php
                $reasons = $blockers[$branch->id] ?? [];
                $shortName = preg_replace('/^Nayla Service\s*[–-]\s*/u', '', $branch->name) ?: $branch->name;
            @endphp
            <article class="store-row" data-branch-card="{{ $branch->code }}">
                {{-- Identitas --}}
                <div class="store-id">
                    <span class="branch-code">{{ $branch->code }}</span>
                    <div class="store-id-text">
                        <strong title="{{ $branch->name }}">{{ $shortName }}</strong>
                        <span>{{ $branch->code === 'NS01' ? 'Cabang utama' : 'Cabang' }}</span>
                        @if ($branch->is_active)
                            <span class="pill is-success">Aktif</span>
                        @else
                            <span class="pill is-muted">Nonaktif</span>
                        @endif
                    </div>
                </div>

                {{-- Alamat --}}
                <form method="POST" action="{{ route('owner.cabang.alamat', $branch) }}" class="store-address">
                    @csrf
                    @method('PATCH')
                    <label class="store-section-title" for="address-{{ $branch->id }}">Alamat toko</label>
                    <textarea id="address-{{ $branch->id }}" name="address" rows="2" maxlength="255" required placeholder="Jalan, kecamatan, kota">{{ $branch->address }}</textarea>
                    <div class="store-address-foot">
                        <span>Tampil di pilihan toko konsultasi &amp; cek status.</span>
                        <button type="submit" class="customer-btn small">Simpan alamat</button>
                    </div>
                </form>

                {{-- Status --}}
                <div class="store-status">
                    <span class="store-section-title">{{ $branch->is_active ? 'Syarat menonaktifkan' : 'Syarat mengaktifkan' }}</span>

                    @error('branch_'.$branch->id)
                        <div class="owner-error" role="alert">
                            @foreach ($errors->get('branch_'.$branch->id) as $message)<div>{{ $message }}</div>@endforeach
                        </div>
                    @enderror

                    <ul class="check-list" @if ($reasons !== []) data-branch-blockers @endif>
                        @forelse ($reasons as $reason)
                            <li class="is-blocked"><i data-lucide="circle-x"></i><span>{{ $reason }}</span></li>
                        @empty
                            <li class="is-ok"><i data-lucide="circle-check"></i><span>Semua syarat terpenuhi.</span></li>
                        @endforelse
                    </ul>

                    <form method="POST" action="{{ route('owner.cabang.status', $branch) }}" class="store-status-form">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="active" value="{{ $branch->is_active ? 0 : 1 }}">
                        @if ($reasons === [])
                            <label class="store-confirm">
                                <input type="checkbox" name="confirm" value="1" required>
                                <span>{{ $branch->is_active
                                    ? 'Saya yakin. Staf toko tidak bisa masuk dan toko hilang dari form konsultasi.'
                                    : 'Saya yakin. Toko langsung tampil ke pelanggan di form konsultasi.' }}</span>
                            </label>
                        @endif
                        <button type="submit" @class(['customer-btn', 'small', 'primary' => ! $branch->is_active, 'danger' => $branch->is_active]) @disabled($reasons !== [])>
                            <i data-lucide="{{ $branch->is_active ? 'power-off' : 'power' }}"></i>
                            <span>{{ $branch->is_active ? 'Nonaktifkan toko' : 'Aktifkan toko' }}</span>
                        </button>
                    </form>
                </div>
            </article>
        @endforeach
    </section>

@endsection
