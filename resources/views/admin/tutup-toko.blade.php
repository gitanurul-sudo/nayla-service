{{-- Slice 12C: Tutup Toko harian oleh Admin (1a). Kas 2b: total laci − modal kembalian vs tunai sistem. --}}
@extends('admin.pesanan.layout')

@php
    use App\Modules\Payments\Models\Payment;
    $rp = fn (int $v) => Payment::rupiah($v);
    $signed = fn (int $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).Payment::rupiah(abs($v));
    $methods = ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'];
@endphp

@section('title', 'Tutup Toko')
@section('heading', 'Tutup Toko')

@section('content')

    <section class="customers-heading">
        <p class="eyebrow">HARI INI · {{ mb_strtoupper($today->locale('id')->translatedFormat('l, j F Y')) }}</p>
        <h2>Tutup Toko</h2>
        <p class="customers-description">Hitung uang di laci lalu simpan. Laporan hari ini langsung terkirim ke Owner. Batas tutup jam 23:00 WIB.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($latest?->isClosed())
        <div class="closing-banner" data-closed>
            <i data-lucide="lock-keyhole"></i>
            <div>
                <strong>Toko sudah ditutup jam {{ $latest->closed_at->setTimezone('Asia/Jakarta')->format('H:i') }} oleh {{ $latest->closer?->name ?? '—' }}.</strong>
                <span>Selisih kas {{ $signed((int) $latest->difference) }}.@if ($lateCount > 0) Ada {{ $lateCount }} transaksi dicatat setelah tutup — tutup ulang agar laporan Owner sesuai.@endif</span>
            </div>
        </div>
    @endif

    <div class="closing-grid">
        <section class="customers-card closing-card">
            <h3>Ringkasan hari ini</h3>
            <dl class="closing-stats">
                <div><dt>Pesanan masuk</dt><dd>{{ $summary['received'] }}</dd></div>
                <div><dt>Selesai</dt><dd>{{ $summary['completed'] }}</dd></div>
                <div><dt>Dibatalkan</dt><dd>{{ $summary['cancelled'] }}</dd></div>
                <div><dt>Sparepart terpakai</dt><dd>{{ $summary['parts_used'] }} pcs</dd></div>
            </dl>
            <table class="closing-table">
                <thead><tr><th scope="col">Metode</th><th scope="col">Masuk</th><th scope="col">Refund</th></tr></thead>
                <tbody>
                    @foreach ($methods as $key => $label)
                        <tr><th scope="row">{{ $label }}</th><td>{{ $rp($summary['payments'][$key]['in']) }}</td><td>{{ $rp($summary['payments'][$key]['refund']) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Total</th><td>{{ $rp($summary['income_total']) }}</td><td>{{ $rp($summary['refund_total']) }}</td></tr></tfoot>
            </table>
            <p class="closing-expected">Tunai seharusnya di laci (di luar modal kembalian): <strong data-expected-cash="{{ $summary['expected_cash'] }}">{{ $rp($summary['expected_cash']) }}</strong></p>
        </section>

        <section class="customers-card closing-card">
            <h3>{{ $latest?->isClosed() ? 'Tutup ulang' : 'Hitung kas' }}</h3>
            <form method="POST" action="{{ route('admin.tutup-toko.store') }}" class="closing-form" data-closing-form>
                @csrf
                <div class="form-field">
                    <label for="drawer_total">Total uang di laci <span aria-hidden="true">*</span></label>
                    <input type="text" inputmode="numeric" id="drawer_total" name="drawer_total" required value="{{ old('drawer_total') }}" placeholder="Rp">
                    <p class="field-hint">Semua uang tunai di laci saat ini, termasuk modal kembalian.</p>
                </div>
                <div class="form-field">
                    <label for="opening_float">Modal kembalian <span aria-hidden="true">*</span></label>
                    <input type="text" inputmode="numeric" id="opening_float" name="opening_float" required value="{{ old('opening_float', $latest?->opening_float) }}" placeholder="Rp">
                    <p class="field-hint">Uang yang memang disiapkan untuk kembalian (tetap di laci). Isi 0 bila tidak ada.</p>
                </div>
                <div class="form-field">
                    <label for="note">Catatan <span class="optional">(wajib bila ada selisih)</span></label>
                    <textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                </div>
                @if ($latest?->isClosed())
                    <div class="form-field">
                        <label for="reason">Alasan tutup ulang <span aria-hidden="true">*</span></label>
                        <input type="text" id="reason" name="reason" maxlength="500" required value="{{ old('reason') }}" placeholder="Contoh: ada pembayaran masuk setelah tutup">
                    </div>
                @endif
                <button type="submit" class="customer-btn primary"><i data-lucide="lock-keyhole"></i><span>{{ $latest?->isClosed() ? 'Tutup ulang' : 'Tutup Toko' }}</span></button>
            </form>
        </section>
    </div>

    @if ($versions->isNotEmpty())
        <section class="customers-card closing-card">
            <h3>Riwayat tutup hari ini</h3>
            <table class="closing-table">
                <thead><tr><th scope="col">Versi</th><th scope="col">Jam</th><th scope="col">Oleh</th><th scope="col">Uang hasil</th><th scope="col">Seharusnya</th><th scope="col">Selisih</th><th scope="col">Catatan / alasan</th></tr></thead>
                <tbody>
                    @foreach ($versions as $v)
                        <tr data-closing-version="{{ $v->version }}">
                            <td>{{ $v->version }}</td>
                            <td>{{ $v->closed_at->setTimezone('Asia/Jakarta')->format('H:i') }}</td>
                            <td>{{ $v->isClosed() ? ($v->closer?->name ?? '—') : 'Sistem (tidak ditutup)' }}</td>
                            <td>{{ $v->countedCash() !== null ? $rp($v->countedCash()) : '—' }}</td>
                            <td>{{ $rp($v->expected_cash) }}</td>
                            <td>{{ $v->difference !== null ? $signed($v->difference) : '—' }}</td>
                            <td>{{ collect([$v->note, $v->reason ? 'Alasan: '.$v->reason : null])->filter()->implode(' · ') ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

@endsection
