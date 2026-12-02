{{-- Pilihan masa garansi per item saat serah terima (Slice 7B, OD-18). Default dari kategori sparepart. --}}
@if ($warrantyRows !== [])
    <div style="flex-basis:100%" data-warranty-fields>
        <p class="field-label" style="margin-top:8px">GARANSI</p>
        <div class="lookup-form" style="flex-wrap:wrap;padding:0">
            @foreach ($warrantyRows as $row)
                <div class="form-field">
                    <label for="warranty_{{ $row['key'] }}">{{ $row['label'] }}{{ $row['quantity'] > 1 ? ' ×'.$row['quantity'] : '' }}</label>
                    <select id="warranty_{{ $row['key'] }}" name="warranty[{{ $row['key'] }}]">
                        @foreach ($dayOptions as $days)
                            <option value="{{ $days }}" @selected($days === $row['default'])>{{ $days === 0 ? 'Tanpa garansi' : $days.' hari' }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
    </div>
@endif
