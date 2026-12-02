{{-- Transfer stok antar cabang (Slice 9A; OD-06). Kirim/bagi stok, terima kiriman masuk, batalkan kiriman keluar. --}}
@extends('admin.pesanan.layout')

@php
    $tz = config('orders.number_timezone');
    $when = fn ($at) => $at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i');
    $itemsText = fn ($transfer) => $transfer->items->map(fn ($i) => $i->sparePart->name.' ×'.$i->quantity)->implode(', ');
@endphp

@section('title', 'Transfer Stok')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.sparepart') }}" class="customer-back">← Katalog Sparepart</a>
        <p class="eyebrow">ANTAR CABANG</p>
        <h2>Transfer Stok</h2>
        <p class="customers-description">Stok cabang ini langsung berkurang saat dikirim. Cabang tujuan klik <strong>Terima</strong> setelah barang sampai. Selama belum diterima, pengirim boleh membatalkan (stok kembali). Koordinasi tetap lewat WhatsApp.</p>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Kiriman masuk menunggu diterima cabang ini. --}}
    <section class="customers-card" id="masuk">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Kiriman Masuk</p>
            <span class="section-caption-meta">{{ $incoming->count() }} menunggu diterima</span>
        </div>
        @if ($incoming->isEmpty())
            <div class="customers-empty"><p>Tidak ada kiriman yang sedang menuju cabang ini.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">No.</th><th scope="col">Dari</th><th scope="col">Barang</th><th scope="col">Dikirim</th><th scope="col">Catatan</th><th scope="col"></th></tr></thead>
                    <tbody>
                        @foreach ($incoming as $transfer)
                            <tr data-incoming="{{ $transfer->id }}">
                                <td>#{{ $transfer->id }}</td>
                                <td>{{ $transfer->fromBranch->name }}</td>
                                <td>{{ $itemsText($transfer) }}</td>
                                <td>{{ $when($transfer->created_at) }}<br><small>{{ $transfer->sender->name }}</small></td>
                                <td>{{ $transfer->note ?? '—' }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.transfer-stok.terima', $transfer->id) }}"
                                          onsubmit="return confirm('Barang sudah sampai dan jumlahnya sesuai? Stok cabang ini akan ditambah.')">
                                        @csrf
                                        <button type="submit" class="customer-btn primary small">Terima</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="customers-card customer-form-card" style="margin-top:24px">
        <p class="field-label">KIRIM / BAGI STOK</p>
        @if ($targets->isEmpty())
            <p class="customers-description" data-no-target>Belum ada cabang aktif lain untuk dikirimi.</p>
        @else
            <p class="customers-description">Satu baris = satu sparepart ke satu cabang. Barang datang di satu toko lalu mau dibagi? Isi beberapa baris dengan tujuan berbeda. Baris kosong diabaikan.</p>
            <form method="POST" action="{{ route('admin.transfer-stok.store') }}" data-transfer-form>
                @csrf
                <input type="hidden" name="batch_token" value="{{ old('batch_token', (string) \Illuminate\Support\Str::uuid()) }}">
                <table class="history-table transfer-lines">
                    <thead><tr><th scope="col">Cabang tujuan</th><th scope="col">Sparepart (stok cabang ini)</th><th scope="col">Jumlah</th></tr></thead>
                    <tbody>
                        @for ($i = 0; $i < $rows; $i++)
                            <tr>
                                <td>
                                    <label class="sr-only" for="to_{{ $i }}">Cabang tujuan baris {{ $i + 1 }}</label>
                                    <select id="to_{{ $i }}" name="lines[{{ $i }}][to_branch_id]" class="toolbar-select">
                                        <option value="">—</option>
                                        @foreach ($targets as $branch)
                                            <option value="{{ $branch->id }}" @selected((int) old("lines.$i.to_branch_id") === $branch->id)>{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <label class="sr-only" for="part_{{ $i }}">Sparepart baris {{ $i + 1 }}</label>
                                    <select id="part_{{ $i }}" name="lines[{{ $i }}][spare_part_id]" class="toolbar-select" style="width:100%">
                                        <option value="">—</option>
                                        @foreach ($parts as $part)
                                            <option value="{{ $part->id }}" @selected((int) old("lines.$i.spare_part_id") === $part->id) @disabled(($part->branchBalance?->available ?? 0) === 0)>
                                                {{ $part->name }} — {{ $part->branchBalance?->available ?? 0 }} pcs
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <label class="sr-only" for="qty_{{ $i }}">Jumlah baris {{ $i + 1 }}</label>
                                    <input type="number" id="qty_{{ $i }}" name="lines[{{ $i }}][quantity]" min="1" max="9999" value="{{ old("lines.$i.quantity") }}" class="toolbar-select" style="width:90px">
                                </td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
                <div class="lookup-form" style="margin-top:12px">
                    <div class="form-field" style="flex:1">
                        <label for="note">Catatan (opsional)</label>
                        <input type="text" id="note" name="note" maxlength="500" value="{{ old('note') }}" placeholder="Contoh: dibawa kurir Pak Budi">
                    </div>
                    <button type="submit" class="customer-btn primary">Kirim</button>
                </div>
            </form>
        @endif
    </section>

    <section class="customers-card" style="margin-top:24px" id="keluar">
        <div class="table-toolbar">
            <p class="table-toolbar-title">Kiriman Keluar (dalam perjalanan)</p>
            <span class="section-caption-meta">{{ $outgoing->count() }} belum diterima</span>
        </div>
        @if ($outgoing->isEmpty())
            <div class="customers-empty"><p>Tidak ada kiriman yang belum diterima.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">No.</th><th scope="col">Ke</th><th scope="col">Barang</th><th scope="col">Dikirim</th><th scope="col">Batalkan</th></tr></thead>
                    <tbody>
                        @foreach ($outgoing as $transfer)
                            <tr data-outgoing="{{ $transfer->id }}">
                                <td>#{{ $transfer->id }}</td>
                                <td>{{ $transfer->toBranch->name }}</td>
                                <td>{{ $itemsText($transfer) }}</td>
                                <td>{{ $when($transfer->created_at) }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.transfer-stok.batal', $transfer->id) }}" class="table-toolbar-form">
                                        @csrf
                                        <label class="sr-only" for="cancel_{{ $transfer->id }}">Alasan batal transfer #{{ $transfer->id }}</label>
                                        <input type="text" id="cancel_{{ $transfer->id }}" name="cancel_reason" maxlength="500" required placeholder="Alasan" class="toolbar-select">
                                        <button type="submit" class="period-apply">Batalkan</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="customers-card" style="margin-top:24px">
        <div class="table-toolbar"><p class="table-toolbar-title">Riwayat Terakhir</p></div>
        @if ($incomingDone->isEmpty() && $outgoingDone->isEmpty())
            <div class="customers-empty"><p>Belum ada transfer selesai.</p></div>
        @else
            <div class="history-table-wrap" style="padding: 0 16px">
                <table class="history-table">
                    <thead><tr><th scope="col">No.</th><th scope="col">Arah</th><th scope="col">Barang</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($outgoingDone->concat($incomingDone)->sortByDesc('id') as $transfer)
                            @php($out = $outgoingDone->contains('id', $transfer->id))
                            <tr data-history="{{ $transfer->id }}">
                                <td>#{{ $transfer->id }}</td>
                                <td>{{ $out ? 'Ke '.$transfer->toBranch->name : 'Dari '.$transfer->fromBranch->name }}</td>
                                <td>{{ $itemsText($transfer) }}</td>
                                <td>{{ $transfer->status->label() }}{{ $transfer->cancel_reason ? ' — '.$transfer->cancel_reason : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

@endsection
