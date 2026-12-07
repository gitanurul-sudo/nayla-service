@extends($ws->layout())

@php($rows = max(3, count((array) old('items', []))))

@section('title', 'Catat Stok Masuk')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <div class="page-narrow">

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('pembelian') }}" class="customer-back">← Stok Masuk</a>
            <div class="detail-title"><h2>Catat Stok Masuk</h2></div>
            <p>Stok cabang ini bertambah saat disimpan. Harga beli menjadi harga modal terkini; harga modal di transaksi lama tidak berubah.</p>
        </div>
    </section>

    @if ($errors->any())
        <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="customers-card customer-form-card">
        <form method="POST" action="{{ $ws->route('pembelian.store') }}" id="purchase-form">
            @csrf
            <input type="hidden" name="submission_token" value="{{ old('submission_token', $token) }}">

            <div class="form-grid">
                <div class="form-field">
                    <label for="supplier_id">Supplier</label>
                    <select id="supplier_id" name="supplier_id">
                        <option value="">— Tanpa supplier —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    <p class="form-hint">Belum ada? <a href="{{ $ws->route('supplier') }}">Tambah supplier</a>.</p>
                </div>
                <div class="form-field">
                    <label for="supplier_invoice">No. nota supplier</label>
                    <input type="text" id="supplier_invoice" name="supplier_invoice" maxlength="100" value="{{ old('supplier_invoice') }}">
                </div>
                <div class="form-field">
                    <label for="order_number">Untuk nota (opsional)</label>
                    <input type="text" id="order_number" name="order_number" maxlength="30" value="{{ old('order_number', $orderNumber) }}" placeholder="NS01-2612-0005">
                    <p class="form-hint">Isi bila dibeli mendadak khusus untuk satu pesanan.</p>
                    @error('order_number') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-field">
                    <label for="purchased_on">Tanggal beli <span aria-hidden="true">*</span></label>
                    <input type="date" id="purchased_on" name="purchased_on" required max="{{ $today }}" value="{{ old('purchased_on', $today) }}">
                    @error('purchased_on') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <table class="history-table" style="margin-top:16px">
                <thead><tr><th>Sparepart</th><th style="width:110px">Jumlah</th><th style="width:170px">Harga beli satuan</th><th style="width:150px">Subtotal</th></tr></thead>
                <tbody id="purchase-rows">
                    @for ($i = 0; $i < $rows; $i++)
                        <tr data-row>
                            <td>
                                <select name="items[{{ $i }}][spare_part_id]" aria-label="Sparepart baris {{ $i + 1 }}" data-part>
                                    <option value="">— Pilih —</option>
                                    @foreach ($parts as $part)
                                        <option value="{{ $part->id }}" data-last-cost="{{ $part->branchBalance?->last_cost }}" @selected((int) old("items.$i.spare_part_id") === $part->id)>
                                            {{ $part->name }}{{ $part->sku ? ' · '.$part->sku : '' }} (stok {{ $part->branchBalance?->available ?? 0 }})
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input type="number" name="items[{{ $i }}][quantity]" min="1" max="100000" value="{{ old("items.$i.quantity") }}" aria-label="Jumlah baris {{ $i + 1 }}" data-qty></td>
                            <td><input type="text" inputmode="numeric" name="items[{{ $i }}][unit_cost]" value="{{ old("items.$i.unit_cost") }}" placeholder="Rp" aria-label="Harga beli baris {{ $i + 1 }}" data-cost></td>
                            <td data-subtotal>—</td>
                        </tr>
                    @endfor
                </tbody>
                <tfoot><tr><th colspan="3" style="text-align:right">Total</th><th id="purchase-total">Rp 0</th></tr></tfoot>
            </table>
            <button type="button" class="customer-btn ghost small" id="add-row" style="margin-top:8px"><i data-lucide="plus"></i><span>Tambah baris</span></button>
            <p class="form-hint">Baris kosong diabaikan. Harga terisi otomatis dari harga modal terakhir bila ada — ubah sesuai nota.</p>

            <div class="form-field wide" style="margin-top:12px">
                <label for="note">Catatan</label>
                <textarea id="note" name="note" maxlength="500" rows="2">{{ old('note') }}</textarea>
            </div>

            <button type="submit" class="customer-btn primary" style="margin-top:16px" data-submit>Simpan Stok Masuk</button>
        </form>
    </section>

    <script @nonce>
        (() => {
            const form = document.getElementById('purchase-form');
            const body = document.getElementById('purchase-rows');
            const max = {{ $maxItems }};
            const digits = (value) => parseInt(String(value).replace(/\D+/g, ''), 10) || 0;
            const rupiah = (value) => 'Rp ' + value.toLocaleString('id-ID');

            const recalc = () => {
                let total = 0;
                body.querySelectorAll('[data-row]').forEach((row) => {
                    const qty = digits(row.querySelector('[data-qty]').value);
                    const cost = digits(row.querySelector('[data-cost]').value);
                    const filled = row.querySelector('[data-part]').value && qty;
                    row.querySelector('[data-subtotal]').textContent = filled ? rupiah(qty * cost) : '—';
                    total += filled ? qty * cost : 0;
                });
                document.getElementById('purchase-total').textContent = rupiah(total);
            };

            body.addEventListener('input', recalc);
            body.addEventListener('change', (event) => {
                if (event.target.matches('[data-part]')) {
                    const cost = event.target.closest('[data-row]').querySelector('[data-cost]');
                    const last = event.target.selectedOptions[0]?.dataset.lastCost;
                    if (!cost.value && last) cost.value = last;
                }
                recalc();
            });

            document.getElementById('add-row').addEventListener('click', () => {
                const rows = body.querySelectorAll('[data-row]');
                if (rows.length >= max) return;
                const clone = rows[0].cloneNode(true);
                const index = rows.length;
                clone.querySelectorAll('select, input').forEach((field) => {
                    field.name = field.name.replace(/items\[\d+\]/, `items[${index}]`);
                    field.setAttribute('aria-label', field.getAttribute('aria-label').replace(/\d+$/, index + 1));
                    field.value = '';
                });
                clone.querySelector('[data-subtotal]').textContent = '—';
                body.appendChild(clone);
            });

            // Cegah klik ganda di sisi browser; server tetap idempoten lewat submission_token.
            form.addEventListener('submit', () => form.querySelector('[data-submit]').disabled = true);
            recalc();
        })();
    </script>

    </div>{{-- /page-narrow --}}

@endsection
