{{-- CR-UJI-31: pratinjau update harga supplier. Langkah: arti angka → barang baru → cek harga → Simpan. --}}
@extends($ws->layout())

@php
    use App\Modules\Inventory\PriceList\SupplierPriceListPlan as Plan;
    use App\Modules\Payments\Models\Payment;

    // Harga toko hanya untuk cabang yang jual sparepart lepas (ITC) dan Owner.
    $fields = array_filter(['cost_price' => 'Modal', 'shop_price' => 'Toko (ITC)', 'install_price' => 'Pasang', 'install_price_min' => 'Terendah'],
        fn ($field) => $field !== 'shop_price' || $ws->showsShopPrice(), ARRAY_FILTER_USE_KEY);
    $money = fn (?int $value) => $value === null ? '—' : Payment::rupiah($value);
    $counts = collect($plan['changed'])->countBy('direction');
    $columnLabels = collect($data['columns'])->pluck('label', 'id');
    $cellsText = fn (string $sheet, array $cells) => collect($cells)->map(fn ($v, $col) => ($columnLabels[$sheet.'|'.$col] ?? 'Kolom').' '.$v)->implode(' · ') ?: '—';
    $dupes = collect($data['duplicates']);
    $dupesDiffer = $dupes->where('differs', true)->values();
    $unclearIds = array_flip(array_column($unclear, 'id'));
    $choiceLabels = ['ignore' => 'Abaikan (tidak dipakai)', 'cost_price' => 'Harga modal', 'shop_price' => 'Harga toko', 'install_price' => 'Harga pasang'];
    $step = 1;
@endphp

@section('title', 'Pratinjau Harga Supplier')
@section('heading', 'Sparepart')

@section('content')

    @include('admin.sparepart._tabs')

    <section class="detail-head">
        <div>
            <a href="{{ $ws->route('sparepart.harga-supplier') }}" class="customer-back">← Unggah file lain</a>
            <div class="detail-title"><h2>{{ $data['file'] }}</h2></div>
            <p>{{ count($data['rows']) }} barang terbaca. Stok tidak berubah; hanya harga katalog (berlaku di semua toko).</p>
        </div>
    </section>

    <ol class="price-steps" aria-label="Langkah">
        <li class="is-done"><span>{{ $step++ }}</span><div><strong>Unggah Excel</strong><small>Selesai.</small></div></li>
        @if ($unclear !== [])
            <li><span>{{ $step++ }}</span><div><strong>Pilih arti angka</strong><small>Di kotak kuning, cek angka tiap barang dan isi harganya. Klik <em>Terapkan</em> untuk melihat hasilnya.</small></div></li>
        @endif
        @if ($plan['new'] !== [])
            <li><span>{{ $step++ }}</span><div><strong>Cek barang baru</strong><small>Pilih <em>Tambah</em>, <em>Sama dengan barang lama</em>, atau <em>Lewati</em>.</small></div></li>
        @endif
        <li><span>{{ $step++ }}</span><div><strong>Cek perubahan harga</strong><small>Merah = naik, hijau = turun.</small></div></li>
        <li><span>{{ $step }}</span><div><strong>Klik Simpan harga</strong><small>Sebelum Simpan, belum ada harga yang berubah.</small></div></li>
    </ol>

    <dl class="import-summary price-list-summary">
        <div><dt>Harga naik</dt><dd data-price-up>{{ $counts->get('up', 0) }}</dd></div>
        <div><dt>Harga turun</dt><dd data-price-down>{{ $counts->get('down', 0) }}</dd></div>
        <div><dt>Harga baru terisi</dt><dd data-price-other>{{ $counts->get('other', 0) + $counts->get('filled', 0) }}</dd></div>
        <div><dt>Tidak berubah</dt><dd data-price-same>{{ $plan['same'] }}</dd></div>
        <div><dt>Belum ada di katalog</dt><dd data-price-new>{{ count($plan['new']) }}</dd></div>
        <div><dt>Tidak ada lagi di Excel</dt><dd data-price-missing>{{ count($plan['missing']) }}</dd></div>
    </dl>

    <form method="POST" action="{{ $ws->route('sparepart.harga-supplier.store', ['token' => $token]) }}" data-price-list-form>
        @csrf

        @if ($errors->any())
            <div class="customer-alert" role="alert">{{ $errors->first() }}</div>
        @endif

    @if ($unclear !== [])
        <details class="customers-card price-list-section price-list-warning" open data-price-unclear="{{ count($unclear) }}">
            <summary id="angka-belum-jelas"><h3>⚠ Angka yang belum jelas artinya ({{ $unclearCounts->sum() }} barang)</h3></summary>
            <div class="price-list-hint price-unclear-help">
                <p>Sheet di bawah punya angka tanpa keterangan harga apa. Klik nama sheet untuk membukanya, lalu:</p>
                <ol>
                    <li><strong>Isi cepat (boleh dilewati):</strong> kalau satu kolom isinya harga yang sama untuk semua barang, pilih artinya lalu klik <em>Terapkan</em>. Kotak harga di bawah terisi otomatis.</li>
                    <li><strong>Cek tiap barang:</strong> kolom <em>Angka di Excel</em> menunjukkan isi asli dari papa. Ketik harga yang benar di kotak Modal / Toko / Pasang / Terendah. Kosong = harga itu tidak diubah.</li>
                    <li>Klik <em>Terapkan</em> untuk melihat hasilnya di tabel bawah, atau langsung <em>Simpan harga</em>. Isian ikut tersimpan.</li>
                </ol>
                <p>Angka ditulis lengkap tanpa titik, contoh <strong>350000</strong> untuk Rp350.000.</p>
            </div>

            <input type="hidden" name="sheet" value="{{ $openSheet }}">
            <input type="hidden" name="hal" value="{{ $page }}">
            <div class="price-unclear-tabs" role="list">
                @foreach ($unclearCounts as $sheet => $count)
                    <button type="submit" name="goto_sheet" value="{{ $sheet }}" role="listitem" formnovalidate
                            formaction="{{ $ws->route('sparepart.harga-supplier.choose', ['token' => $token]) }}"
                            @class(['price-unclear-tab', 'is-open' => $openSheet === $sheet]) @if ($openSheet === $sheet) aria-current="true" @endif>
                        {{ $sheet }} <span>{{ $count }}</span>
                    </button>
                @endforeach
            </div>

            @if ($openSheet === null)
                <p class="price-list-hint price-unclear-empty">Pilih salah satu sheet di atas untuk mengisi harganya. Sheet yang tidak dibuka tidak berubah ("Abaikan").</p>
            @else
                @php($sheetColumns = collect($unclear)->where('sheet', $openSheet))
                <div class="price-unclear-sheet" data-price-unclear-sheet="{{ $openSheet }}">
                    <div class="price-unclear-quick">
                        <span>Isi cepat:</span>
                        @foreach ($sheetColumns as $column)
                            <label data-price-unclear-row="{{ $column['id'] }}">
                                <span>{{ $column['label'] }} =</span>
                                <select name="choice[{{ $column['id'] }}]" aria-label="Arti {{ $column['label'] }} di sheet {{ $openSheet }}">
                                    @foreach ($choiceLabels as $value => $label)
                                        @continue($value === 'shop_price' && ! $ws->showsShopPrice() && ($data['choices'][$column['id']] ?? null) !== 'shop_price')
                                        <option value="{{ $value }}" @selected(($data['choices'][$column['id']] ?? 'ignore') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <table class="history-table price-list-table price-unclear-table">
                        <thead>
                            <tr>
                                <th scope="col">Barang</th>
                                <th scope="col">Angka di Excel</th>
                                @foreach ($fields as $label)
                                    <th scope="col" class="num">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($openRows as $row)
                                @php($now = $catalog[$row['key']] ?? null)
                                <tr data-price-unclear-item="{{ $row['key'] }}">
                                    <td>
                                        <strong>{{ trim($row['name'].' · '.$row['variant'], ' ·') }}</strong>
                                        <span class="cell-sub">baris {{ $row['line'] }} ·
                                            @if ($now)
                                                katalog sekarang: {{ collect($fields)->map(fn ($label, $field) => $now->{$field} !== null ? $label.' '.$money($now->{$field}) : null)->filter()->implode(', ') ?: 'belum ada harga' }}
                                            @else
                                                belum ada di katalog
                                            @endif
                                        </span>
                                    </td>
                                    <td class="price-unclear-raw">
                                        @foreach ($row['cells'] as $col => $text)
                                            <span @class(['is-unclear' => isset($unclearIds[$row['sheet'].'|'.$col])])>{{ $columnLabels[$row['sheet'].'|'.$col] ?? 'Kolom' }}: <b>{{ $text }}</b></span>
                                        @endforeach
                                    </td>
                                    @foreach ($fields as $field => $label)
                                        <td class="num">
                                            <input type="text" name="price[{{ $row['key'] }}][{{ $field }}]" value="{{ $row['prices'][$field] ?? '' }}"
                                                   inputmode="numeric" pattern="[0-9]*" maxlength="9" placeholder="—" data-price-input
                                                   aria-label="{{ $label }} {{ $row['name'] }}">
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($pages > 1)
                        <nav class="price-unclear-pages" aria-label="Halaman {{ $openSheet }}">
                            <span>Halaman {{ $page }} dari {{ $pages }}</span>
                            @for ($p = 1; $p <= $pages; $p++)
                                <button type="submit" name="goto_page" value="{{ $p }}" formnovalidate
                                        formaction="{{ $ws->route('sparepart.harga-supplier.choose', ['token' => $token]) }}"
                                        @class(['price-unclear-tab', 'is-open' => $p === $page])>{{ $p }}</button>
                            @endfor
                        </nav>
                    @endif
                </div>
            @endif

            <div class="price-list-actions">
                <button type="submit" class="customer-btn ghost" formaction="{{ $ws->route('sparepart.harga-supplier.choose', ['token' => $token]) }}" formnovalidate>
                    <i data-lucide="refresh-cw"></i><span>Terapkan (lihat hasil dulu)</span>
                </button>
            </div>
        </details>
    @endif


        @php($needPick = collect($plan['doubles'])->whereNull('auto')->count())
        @if ($plan['doubles'] !== [])
            <details @class(['customers-card', 'price-list-section', 'price-list-warning' => $needPick > 0]) open data-price-doubles="{{ count($plan['doubles']) }}" data-price-doubles-pick="{{ $needPick }}">
                <summary><h3>Barang dobel di Excel ({{ count($plan['doubles']) }}){{ $needPick > 0 ? ' · '.$needPick.' perlu dipilih' : '' }}</h3></summary>
                <p class="price-list-hint">Barang ini ada di beberapa sheet dengan harga beda, padahal di katalog cuma satu. Yang dipakai otomatis: sheet yang harganya <strong>berubah</strong> dibanding file sebelumnya (berarti baru diperbarui papa). Kalau tidak ada yang berubah, tetap pakai sheet yang dipakai terakhir. Kalau dua-duanya berubah, pilih sendiri. Pilihan bisa diganti.</p>
                @php($doubleSheets = collect($plan['doubles'])->flatMap(fn ($d) => array_column($d['options'], 'sheet'))->unique()->sort()->values())
                @if ($doubleSheets->count() > 1)
                    <div class="price-list-bulk" data-price-bulk>
                        <span>Pakai satu sheet untuk semua:</span>
                        @foreach ($doubleSheets as $sheet)
                            <button type="button" class="customer-btn ghost" data-pick-sheet="{{ $sheet }}">{{ $sheet }}</button>
                        @endforeach
                    </div>
                @endif
                <div class="price-list-scroll">
                    <table class="history-table import-table price-list-table">
                        <thead>
                            <tr>
                                <th scope="col">Barang</th>
                                <th scope="col">Katalog sekarang</th>
                                <th scope="col">Pakai harga dari</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($plan['doubles'] as $double)
                                <tr data-price-double-row="{{ $double['id'] }}">
                                    <td>
                                        <strong>{{ $double['name'] }}</strong>
                                        @if ($double['auto'] === null)
                                            <span class="cell-sub is-unclear">Dua sheet berubah dengan harga beda: pilih salah satu.</span>
                                        @endif
                                    </td>
                                    <td>
                                        @forelse (array_intersect_key(array_filter($double['current'] ?? [], fn ($v) => $v !== null), $fields) as $field => $value)
                                            <span class="price-list-price">{{ $fields[$field] }} {{ $money($value) }}</span>
                                        @empty
                                            Belum ada
                                        @endforelse
                                    </td>
                                    <td>
                                        @foreach ($double['options'] as $option)
                                            <label class="price-list-choice">
                                                <input type="radio" name="twin[{{ $double['id'] }}]" value="{{ $option['key'] }}" data-sheet="{{ $option['sheet'] }}" @checked($double['chosen'] === $option['key']) @required($double['auto'] === null)>
                                                <span>
                                                    <strong>{{ $option['sheet'] }}</strong> baris {{ $option['line'] }}{{ $option['changed'] && $double['current'] !== null ? ($option['since'] === 'file' ? ' · berubah dari file lalu' : ' · beda dengan katalog') : '' }}{{ ($double['remembered'] ?? null) === $option['key'] ? ' · dipakai terakhir' : '' }}
                                                    @forelse (array_intersect_key($option['prices'], $fields) as $field => $value)
                                                        <span class="price-list-price">{{ $fields[$field] }} {{ $money($value) }}</span>
                                                    @empty
                                                        <span class="price-list-price">Tanpa harga</span>
                                                    @endforelse
                                                </span>
                                            </label>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        @php($otherTwins = array_values(array_filter($plan['twins'], fn ($row) => empty($row['double']))))
        @if ($otherTwins !== [])
            <details class="customers-card price-list-section" data-price-twins="{{ count($otherTwins) }}">
                <summary><h3>Nama sudah dipakai barang lain ({{ count($otherTwins) }})</h3></summary>
                <p class="price-list-hint">Nama barang ini sudah ada di katalog tapi terhubung ke baris lain, jadi baris ini tidak dipakai. Harga barang di katalog tidak diubah.</p>
                <ul class="price-list-missing">
                    @foreach ($otherTwins as $row)
                        <li>{{ $row['full'] }} <span class="cell-sub">{{ $row['sheet'] }} baris {{ $row['line'] }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if ($plan['new'] !== [])
            <details class="customers-card price-list-section" open>
                <summary><h3>Barang belum ada di katalog ({{ count($plan['new']) }})</h3></summary>
                <p class="price-list-hint">Barang baru dari supplier. Kalau ada saran "sama dengan", cek dulu: kalau barangnya memang sama, harga barang lama yang diperbarui.</p>
                <div class="price-list-scroll">
                    <table class="history-table import-table price-list-table">
                        <thead>
                            <tr>
                                <th scope="col">Barang di Excel</th>
                                <th scope="col">Harga</th>
                                <th scope="col">Pilihan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($plan['new'] as $row)
                                <tr data-price-new-row="{{ $row['key'] }}">
                                    <td><strong>{{ $row['full'] }}</strong><span class="cell-sub">{{ $row['sheet'] }} baris {{ $row['line'] }} · {{ $row['category'] }}</span></td>
                                    <td>
                                        @forelse (array_intersect_key($row['prices'], $fields) as $field => $value)
                                            <span class="price-list-price">{{ $fields[$field] }} {{ $money($value) }}</span>
                                        @empty
                                            —
                                        @endforelse
                                    </td>
                                    <td>
                                        <select name="decision[{{ $row['key'] }}]" aria-label="Pilihan untuk {{ $row['full'] }}">
                                            @if ($row['suggestion'])
                                                <option value="{{ Plan::DECISION_LINK }}" @selected($row['default'] === Plan::DECISION_LINK)>Sama dengan barang lama</option>
                                            @endif
                                            @if ($row['category_id'])
                                                <option value="{{ Plan::DECISION_NEW }}" @selected($row['default'] === Plan::DECISION_NEW)>Tambah barang baru</option>
                                            @endif
                                            <option value="{{ Plan::DECISION_SKIP }}" @selected($row['default'] === Plan::DECISION_SKIP)>Lewati</option>
                                        </select>
                                        @if ($row['suggestion'])
                                            <span class="cell-sub">{{ $row['suggestion']['reason'] }}: {{ $row['suggestion']['name'] }}</span>
                                        @elseif (! $row['category_id'])
                                            <span class="cell-sub">Kategori "{{ $row['category'] }}" belum ada di aplikasi.</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        @php($singleChanges = array_values(array_filter($plan['changed'], fn ($c) => empty($c['double']))))
        @php($linkedDoubles = array_values(array_filter($plan['doubles'], fn ($d) => $d['linked'])))
        @php($hasRows = $singleChanges !== [] || collect($linkedDoubles)->contains(fn ($d) => array_filter($d['alternatives']) !== []))
        <details class="customers-card price-list-section" open data-price-changed-section
                 data-same-base="{{ $plan['same'] - collect($linkedDoubles)->filter(fn ($d) => $d['chosen'] === null || ($d['alternatives'][$d['chosen']] ?? null) === null)->count() }}">
            <summary><h3>Harga berubah (<span data-price-changed-count>{{ count($plan['changed']) }}</span>)</h3></summary>
            <p class="price-list-hint" data-price-changed-empty @if ($plan['changed'] !== []) hidden @endif>Tidak ada harga yang berubah.</p>
            @if ($hasRows)
                <p class="price-list-hint" data-price-changed-note @if ($plan['changed'] === []) hidden @endif>Merah = naik, hijau = turun. Angka salah? Betulkan Excel lalu unggah ulang, atau ubah di katalog setelah disimpan.</p>
                <div class="price-list-scroll" data-price-changed-table @if ($plan['changed'] === []) hidden @endif>
                    <table class="history-table import-table price-list-table">
                        <thead>
                            <tr>
                                <th scope="col">Barang di katalog</th>
                                <th scope="col">Perubahan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($singleChanges as $change)
                                @include('admin.sparepart._harga-supplier-change-row', ['change' => $change])
                            @endforeach
                            @foreach ($linkedDoubles as $double)
                                @foreach (array_filter($double['alternatives']) as $optionKey => $change)
                                    @include('admin.sparepart._harga-supplier-change-row', ['change' => $change, 'doubleId' => $double['id'], 'optionKey' => $optionKey, 'hidden' => $double['chosen'] !== $optionKey])
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </details>

        <div class="price-save-bar">
            <p><span data-price-changed-count>{{ count($plan['changed']) }}</span> harga berubah · {{ count($plan['new']) }} barang baru diproses sesuai pilihan. Belum ada yang tersimpan sebelum tombol ini diklik.</p>
            <button type="submit" class="customer-btn primary" data-confirm="Simpan harga sekarang? Harga katalog berubah untuk semua cabang."><i data-lucide="check"></i><span>Simpan harga</span></button>
        </div>
    </form>

    @if ($dupesDiffer->isNotEmpty())
        <details class="customers-card price-list-section price-list-warning" data-price-dupes="{{ $dupesDiffer->count() }}">
            <summary><h3>⚠ Barang ditulis dua kali dengan harga beda ({{ $dupesDiffer->count() }})</h3></summary>
            <p class="price-list-hint">Barang yang sama muncul dua kali di sheet yang sama. Yang dipakai baris paling atas. Kalau yang benar baris bawah, perbaiki Excel lalu unggah ulang, atau ubah di katalog setelah disimpan.</p>
            <div class="price-list-scroll">
                <table class="history-table import-table price-list-table">
                    <thead>
                        <tr>
                            <th scope="col">Barang</th>
                            <th scope="col">Dipakai (baris atas)</th>
                            <th scope="col">Tidak dipakai (baris bawah)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dupesDiffer as $dupe)
                            <tr>
                                <td><strong>{{ $dupe['name'] }}</strong><span class="cell-sub">{{ $dupe['sheet'] }}</span></td>
                                <td>baris {{ $dupe['first_line'] }}<span class="cell-sub">{{ $cellsText($dupe['sheet'], $dupe['kept']) }}</span></td>
                                <td>baris {{ $dupe['line'] }}<span class="cell-sub">{{ $cellsText($dupe['sheet'], $dupe['skipped']) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    @if ($plan['missing'] !== [])
        <details class="customers-card price-list-section">
            <summary><h3>Tidak ada lagi di Excel ({{ count($plan['missing']) }})</h3></summary>
            <p class="price-list-hint">Barang ini tetap di katalog dan harganya tidak diubah. Nonaktifkan manual bila memang tidak dijual lagi.</p>
            <ul class="price-list-missing">
                @foreach ($plan['missing'] as $part)
                    <li><a href="{{ $ws->route('sparepart.show', $part['id']) }}">{{ $part['name'] }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($data['notes'] !== [] || $data['skipped_sheets'] !== [] || $dupes->where('differs', false)->isNotEmpty())
        <details class="customers-card price-list-section">
            <summary><h3>Bagian Excel yang tidak dipakai</h3></summary>
            <ul class="price-list-missing">
                @if ($dupes->where('differs', false)->isNotEmpty())
                    <li>{{ $dupes->where('differs', false)->count() }} baris ditulis dua kali dengan harga sama — cukup dipakai sekali.</li>
                @endif
                @if ($data['skipped_sheets'] !== [])
                    <li>Sheet yang tidak dikenal: {{ implode(', ', $data['skipped_sheets']) }}.</li>
                @endif
                @foreach ($data['notes'] as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        </details>
    @endif

    @push('scripts')
        <script @nonce>
            (() => {
                // Ganti sheet barang dobel → baris "Harga berubah" dan semua angka ikut, tanpa reload.
                const section = document.querySelector('[data-price-changed-section]');
                const refresh = () => {
                    const rows = document.querySelectorAll('[data-double-alt]');
                    rows.forEach((row) => {
                        const radio = document.querySelector(`[data-price-double-row="${row.dataset.doubleAlt}"] input[type=radio]:checked`);
                        row.hidden = !radio || radio.value !== row.dataset.option;
                    });
                    const visible = [...section.querySelectorAll('tr[data-price-changed-row]')].filter((row) => !row.hidden);
                    const count = (direction) => visible.filter((row) => direction.includes(row.dataset.direction)).length;
                    const doubles = new Set([...rows].map((row) => row.dataset.doubleAlt));
                    const sameDoubles = [...doubles].filter((id) => !visible.some((row) => row.dataset.doubleAlt === id)).length;
                    document.querySelectorAll('[data-price-changed-count]').forEach((el) => { el.textContent = visible.length; });
                    const set = (selector, value) => { const el = document.querySelector(selector); if (el) el.textContent = value; };
                    set('[data-price-up]', count(['up']));
                    set('[data-price-down]', count(['down']));
                    set('[data-price-other]', count(['other', 'filled']));
                    set('[data-price-same]', Number(section.dataset.sameBase) + sameDoubles);
                    section.querySelector('[data-price-changed-empty]').hidden = visible.length > 0;
                    section.querySelectorAll('[data-price-changed-note], [data-price-changed-table]').forEach((el) => { el.hidden = visible.length === 0; });
                };
                document.querySelectorAll('[data-price-double-row] input[type=radio]').forEach((radio) => radio.addEventListener('change', refresh));
                document.querySelector('[data-price-bulk]')?.addEventListener('click', (e) => {
                    const button = e.target.closest('[data-pick-sheet]');
                    if (!button) return;
                    document.querySelectorAll('[data-price-double-row]').forEach((row) => {
                        const radio = [...row.querySelectorAll('input[type=radio][data-sheet]')].find((r) => r.dataset.sheet === button.dataset.pickSheet);
                        if (radio) radio.checked = true;
                    });
                    refresh();
                });
            })();
        </script>
    @endpush

@endsection
