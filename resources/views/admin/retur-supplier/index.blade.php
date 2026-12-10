@extends($ws->layout())

@section('title', 'Retur Supplier')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="page-head">
        <p>Barang retur keluar dari stok saat dikirim. Jawaban supplier bisa dipecah: tukar barang (masuk stok tersedia), potong nota / uang kembali, atau ditolak (kembali ke stok asal). Tidak bisa diubah/dihapus.</p>
    </section>

    <section class="customers-card customer-form-card">
        <p class="field-label">KIRIM RETUR</p>
        @if ($errors->any())
            <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
        @endif
        @if ($suppliers->isEmpty())
            <p class="customers-description">Belum ada supplier aktif. <a href="{{ $ws->route('supplier') }}">Tambah supplier</a> dulu.</p>
        @else
            {{-- Banyak barang sekaligus (CR-UJI-13); tiap baris boleh beda supplier. --}}
            @php($oldItems = array_values((array) old('items', [])) ?: [['supplier_id' => null, 'spare_part_id' => $preselect, 'source' => 'rusak', 'quantity' => 1, 'reason' => '']])
            <form method="POST" action="{{ $ws->route('retur-supplier.store') }}" class="return-form" data-return-form>
                @csrf
                <input type="hidden" name="submission_token" value="{{ $token }}">
                <div class="return-meta">
                    <div class="form-field">
                        <label for="sent_on">Tanggal kirim</label>
                        <input type="date" id="sent_on" name="sent_on" required max="{{ $today }}" value="{{ old('sent_on', $today) }}">
                    </div>
                    <p class="form-hint">Satu baris = satu barang. Barang dari supplier berbeda boleh dicatat sekaligus — pilih supplier di tiap baris.</p>
                </div>

                <div class="return-head" aria-hidden="true">
                    <span>Supplier</span><span>Sparepart</span><span>Dari</span><span>Jumlah</span><span>Alasan</span><span></span>
                </div>
                <div class="return-rows" id="return-rows">
                    @foreach ($oldItems as $i => $item)
                        <div class="return-row" data-return-row>
                            <select name="items[{{ $i }}][supplier_id]" required aria-label="Supplier">
                                <option value="">— Pilih —</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int) ($item['supplier_id'] ?? 0) === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            <select name="items[{{ $i }}][spare_part_id]" required aria-label="Sparepart">
                                <option value="">— Pilih barang —</option>
                                @foreach ($parts as $part)
                                    <option value="{{ $part->id }}" @selected((int) ($item['spare_part_id'] ?? 0) === $part->id)>
                                        {{ $part->name }} — tersedia {{ $part->branchBalance?->available ?? 0 }}, rusak {{ $part->branchBalance?->damaged ?? 0 }}
                                    </option>
                                @endforeach
                            </select>
                            <select name="items[{{ $i }}][source]" required aria-label="Dari">
                                @foreach ($sources as $source)
                                    <option value="{{ $source->value }}" @selected(($item['source'] ?? 'rusak') === $source->value)>{{ $source->label() }}</option>
                                @endforeach
                            </select>
                            <div class="stockin-qty" role="group" aria-label="Jumlah">
                                <button type="button" class="qty-btn" data-step="-1" aria-label="Kurangi">−</button>
                                <input type="number" name="items[{{ $i }}][quantity]" min="1" max="100000" required value="{{ $item['quantity'] ?? 1 }}" aria-label="Jumlah">
                                <button type="button" class="qty-btn" data-step="1" aria-label="Tambah">+</button>
                            </div>
                            <input type="text" name="items[{{ $i }}][reason]" maxlength="500" required value="{{ $item['reason'] ?? '' }}" placeholder="mis. LCD bergaris dari awal" aria-label="Alasan">
                            <button type="button" class="stockin-remove" data-remove aria-label="Hapus baris"><i data-lucide="x" aria-hidden="true"></i></button>
                        </div>
                    @endforeach
                </div>
                <div class="return-actions">
                    <button type="button" class="customer-btn ghost small" data-add-row><i data-lucide="plus"></i><span>Tambah barang</span></button>
                    <button type="submit" class="customer-btn primary">Kirim Retur</button>
                </div>
            </form>
            <script @nonce>
                (() => {
                    // Tambah/hapus baris; supplier baris baru = supplier baris terakhir (sering sama).
                    const rows = document.getElementById('return-rows');
                    const max = {{ $maxItems }};
                    const renumber = () => rows.querySelectorAll('[data-return-row]').forEach((row, i) => {
                        row.querySelectorAll('[name^="items["]').forEach((f) => { f.name = f.name.replace(/items\[\d+\]/, `items[${i}]`); });
                        row.querySelector('[data-remove]').hidden = rows.children.length === 1;
                    });
                    document.querySelector('[data-add-row]').addEventListener('click', () => {
                        if (rows.children.length >= max) return;
                        const last = rows.lastElementChild;
                        const row = last.cloneNode(true);
                        row.querySelectorAll('input[type=text]').forEach((f) => { f.value = ''; });
                        row.querySelector('input[type=number]').value = 1;
                        row.querySelectorAll('select').forEach((s, i) => { s.value = i === 0 ? last.querySelector('select').value : (i === 2 ? last.querySelectorAll('select')[2].value : ''); });
                        rows.appendChild(row);
                        renumber();
                        (row.querySelector('select').value ? row.querySelectorAll('select')[1] : row.querySelector('select')).focus();
                    });
                    rows.addEventListener('click', (e) => {
                        const step = e.target.closest('[data-step]');
                        if (step) { const input = step.parentElement.querySelector('input'); input.value = Math.max(1, (parseInt(input.value, 10) || 0) + Number(step.dataset.step)); return; }
                        const remove = e.target.closest('[data-remove]');
                        if (remove && rows.children.length > 1) { remove.closest('[data-return-row]').remove(); renumber(); }
                    });
                    renumber();
                })();
            </script>
        @endif
    </section>

    <section class="customers-card">
        <div style="padding:16px 16px 0;display:flex;gap:8px">
            <a href="{{ $ws->route('retur-supplier') }}" class="customer-btn small {{ $open ? 'primary' : 'ghost' }}">Menunggu jawaban</a>
            <a href="{{ $ws->route('retur-supplier', ['status' => 'semua']) }}" class="customer-btn small {{ $open ? 'ghost' : 'primary' }}">Semua</a>
        </div>
        @if ($returns->isEmpty())
            <p class="customers-description" style="padding:16px">{{ $open ? 'Tidak ada retur yang menunggu jawaban supplier.' : 'Belum ada retur.' }}</p>
        @else
            <table class="history-table" style="margin-top:12px">
                <thead><tr><th>Tanggal</th><th>Supplier</th><th>Sparepart</th><th>Dari</th><th>Jumlah</th><th>Menunggu</th><th></th></tr></thead>
                <tbody>
                    @foreach ($returns as $return)
                        <tr>
                            <td>{{ $return->sent_on->locale('id')->translatedFormat('j M Y') }}</td>
                            <td>{{ $return->supplier->name }}</td>
                            <td>{{ $return->sparePart->name }}</td>
                            <td>{{ $return->source->label() }}</td>
                            <td>{{ $return->quantity }} pcs</td>
                            <td data-pending>{{ $return->pendingQuantity() }} pcs</td>
                            <td><a href="{{ $ws->route('retur-supplier.show', $return) }}" class="customer-btn ghost small">Detail</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($returns->hasPages())
                <nav class="customer-pagination" aria-label="Navigasi retur" style="margin:12px 16px">
                    @unless ($returns->onFirstPage())<a href="{{ $returns->previousPageUrl() }}" class="customer-btn small" rel="prev">Sebelumnya</a>@endunless
                    <span class="page-info">Halaman {{ $returns->currentPage() }} dari {{ $returns->lastPage() }}</span>
                    @if ($returns->hasMorePages())<a href="{{ $returns->nextPageUrl() }}" class="customer-btn small" rel="next">Berikutnya</a>@endif
                </nav>
            @endif
        @endif
    </section>

@endsection
