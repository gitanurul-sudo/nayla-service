{{-- Satu baris "Harga berubah" (pratinjau Harga Supplier). Baris barang dobel diberi data-double-alt + data-option dan ditukar di layar saat pilihan sheet diganti. --}}
<tr data-price-changed-row="{{ $change['part_id'] }}" data-direction="{{ $change['direction'] }}"
    @isset($doubleId) data-double-alt="{{ $doubleId }}" data-option="{{ $optionKey }}" @endisset @if ($hidden ?? false) hidden @endif>
    <td><strong>{{ $change['part_name'] }}</strong><span class="cell-sub">{{ $change['sheet'] }} baris {{ $change['line'] }}</span></td>
    <td>
        @foreach (array_intersect_key($change['after'], $fields) as $field => $value)
            <span @class(['price-list-change', 'is-up' => $value !== null && $change['before'][$field] !== null && $value > $change['before'][$field], 'is-down' => $value !== null && $change['before'][$field] !== null && $value < $change['before'][$field]])>
                {{ $fields[$field] }}: {{ $money($change['before'][$field]) }} → <strong>{{ $money($value) }}</strong>
            </span>
        @endforeach
    </td>
</tr>
