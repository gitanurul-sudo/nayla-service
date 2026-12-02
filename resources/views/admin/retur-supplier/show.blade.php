@extends('admin.pesanan.layout')

@php($rupiah = fn (int $amount) => \App\Modules\Purchases\Models\Purchase::rupiah($amount))
@php($tz = config('orders.number_timezone'))

@section('title', 'Detail Retur Supplier')
@section('heading', 'Sparepart')

@section('content')

    <section class="customers-heading">
        <a href="{{ route('admin.retur-supplier') }}" class="customer-back">← Retur Supplier</a>
        <p class="eyebrow">RETUR #{{ $return->id }} · {{ $return->sent_on->locale('id')->translatedFormat('j F Y') }}</p>
        <h2>{{ $return->sparePart->name }} — {{ $return->quantity }} pcs</h2>
        <p class="customers-description">
            Ke {{ $return->supplier->name }} · dari {{ mb_strtolower($return->source->label()) }} · alasan: {{ $return->reason }}<br>
            Dicatat {{ $return->creator->name }}, {{ $return->created_at->copy()->setTimezone($tz)->locale('id')->translatedFormat('j M Y, H:i') }}
        </p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">JAWABAN SUPPLIER · MENUNGGU <span data-pending>{{ $pending }}</span> PCS</p>

        @if ($return->outcomes->isNotEmpty())
            <table class="history-table">
                <thead><tr><th>Tanggal</th><th>Hasil</th><th>Jumlah</th><th>Nominal</th><th>Catatan</th><th>Oleh</th></tr></thead>
                <tbody>
                    @foreach ($return->outcomes as $outcome)
                        <tr>
                            <td>{{ $outcome->resolved_on->locale('id')->translatedFormat('j M Y') }}</td>
                            <td>{{ $outcome->result->label() }}</td>
                            <td>{{ $outcome->quantity }} pcs</td>
                            <td>{{ $outcome->amount !== null ? $rupiah($outcome->amount) : '—' }}</td>
                            <td>{{ $outcome->note ?? '—' }}</td>
                            <td>{{ $outcome->creator->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($pending > 0)
            @if ($errors->any())
                <div class="customer-alert" role="alert" style="margin-top:12px">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('admin.retur-supplier.hasil', $return) }}" class="lookup-form" style="flex-wrap:wrap;margin-top:12px">
                @csrf
                <input type="hidden" name="submission_token" value="{{ $token }}">
                <div class="form-field">
                    <label for="result">Hasil</label>
                    <select id="result" name="result" required>
                        @foreach ($results as $result)
                            <option value="{{ $result->value }}" @selected(old('result') === $result->value)>{{ $result->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label for="quantity">Jumlah (pcs)</label>
                    <input type="number" id="quantity" name="quantity" min="1" max="{{ $pending }}" required value="{{ old('quantity', $pending) }}" style="width:90px">
                </div>
                <div class="form-field">
                    <label for="amount">Nominal (potong nota / uang kembali)</label>
                    <input type="text" inputmode="numeric" id="amount" name="amount" maxlength="15" value="{{ old('amount') }}">
                </div>
                <div class="form-field">
                    <label for="resolved_on">Tanggal</label>
                    <input type="date" id="resolved_on" name="resolved_on" required max="{{ $today }}" value="{{ old('resolved_on', $today) }}">
                </div>
                <div class="form-field" style="flex:1;min-width:200px">
                    <label for="note">Catatan (wajib bila ditolak)</label>
                    <input type="text" id="note" name="note" maxlength="500" value="{{ old('note') }}">
                </div>
                <button type="submit" class="customer-btn primary">Simpan Hasil</button>
            </form>
            <p class="form-hint">Tukar barang → stok tersedia bertambah. Ditolak → barang kembali ke {{ mb_strtolower($return->source->label()) }}.</p>
        @else
            <p class="customers-description" data-return-done>Retur selesai — semua barang sudah dijawab supplier.</p>
        @endif
    </section>

@endsection
