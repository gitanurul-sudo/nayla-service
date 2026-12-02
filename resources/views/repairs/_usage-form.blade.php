{{-- Form Simpan Pemakaian (§14.4.4; AT-29): memilih belum mengurangi stok, simpan baru mengurangi. --}}
<p class="field-label" style="margin-top:16px">CATAT PEMAKAIAN SPAREPART</p>
<form method="POST" action="{{ $usageRoute }}" data-usage-form>
    @csrf
    <input type="hidden" name="batch_token" value="{{ $usageToken }}">
    <table class="history-table">
        <thead><tr><th>Sparepart (stok cabang ini)</th><th style="width:110px">Jumlah</th></tr></thead>
        <tbody data-usage-rows>
            @for ($i = 0; $i < 3; $i++)
                <tr data-usage-row>
                    <td>
                        <select name="items[{{ $i }}][spare_part_id]" aria-label="Sparepart baris {{ $i + 1 }}">
                            <option value="">— Pilih —</option>
                            @foreach ($partOptions as $part)
                                @php($stock = $part->branchBalance?->available ?? 0)
                                <option value="{{ $part->id }}" @disabled($stock < 1)>
                                    {{ $part->is_needed ? '★ ' : '' }}{{ $part->name }}{{ $part->sku ? ' · '.$part->sku : '' }} — {{ $stock < 1 ? 'Stok Habis' : 'stok '.$stock }}
                                </option>
                            @endforeach
                        </select>
                    </td>
                    <td><input type="number" name="items[{{ $i }}][quantity]" min="1" max="1000" aria-label="Jumlah baris {{ $i + 1 }}"></td>
                </tr>
            @endfor
        </tbody>
    </table>
    <button type="button" class="customer-btn ghost small" data-usage-add style="margin-top:8px"><i data-lucide="plus"></i><span>Tambah baris</span></button>
    <button type="submit" class="customer-btn primary" style="margin-top:8px" data-usage-submit
            onclick="return confirm('Simpan pemakaian? Stok cabang langsung dikurangi.')">Simpan Pemakaian</button>
    <p class="form-hint">★ = kebutuhan dari diagnosis. Stok berkurang saat disimpan. Salah catat? Minta Admin mencatat pengembalian.</p>
</form>
<script>
    (() => {
        const form = document.currentScript.previousElementSibling;
        const body = form.querySelector('[data-usage-rows]');
        form.querySelector('[data-usage-add]').addEventListener('click', () => {
            const rows = body.querySelectorAll('[data-usage-row]');
            if (rows.length >= {{ $maxUsageItems }}) return;
            const clone = rows[0].cloneNode(true);
            clone.querySelectorAll('select, input').forEach((field) => {
                field.name = field.name.replace(/items\[\d+\]/, `items[${rows.length}]`);
                field.setAttribute('aria-label', field.getAttribute('aria-label').replace(/\d+$/, rows.length + 1));
                field.value = '';
            });
            body.appendChild(clone);
        });
        form.addEventListener('submit', () => { form.querySelector('[data-usage-submit]').disabled = true; });
    })();
</script>
