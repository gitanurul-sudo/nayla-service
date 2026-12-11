<section id="cek-status" class="status-section">
    <div class="main">

    <!-- JUDUL -->
    <section class="heading">
        <p class="eyebrow">TRACKING SERVICE</p>

        <h1>Cek progres perangkatmu.</h1>

        <p class="heading-desc">
            Masukkan nomor nota dan 4 digit terakhir nomor WhatsApp yang didaftarkan saat servis.
        </p>
    </section>

    {{-- Slice 4: nomor nota + 4 digit WA (keputusan 1a). Simulasi localStorage & tombol setuju/tolak dihapus (OD-33). --}}
    <form class="search-card track-form" method="POST" action="{{ route('customer.status.cek') }}" novalidate data-tracking-form>
        @csrf

        {{-- CR-UJI-27: dua kolom sejajar + tombol penuh; label & petunjuk terbaca jelas. --}}
        <div class="track-form-fields">
            <div class="track-field">
                <label for="orderInput">Nomor nota</label>
                <input
                    type="text"
                    id="orderInput"
                    name="nomor_nota"
                    value="{{ old('nomor_nota') }}"
                    placeholder="NS01-2612-0001"
                    maxlength="30"
                    autocomplete="off"
                    autocapitalize="characters"
                    required
                >
                <small>Ada di bukti/nota penerimaan servis.</small>
            </div>

            <div class="track-field track-field-wa">
                <label for="wa4Input">4 angka terakhir WhatsApp</label>
                <div class="track-wa">
                    <span aria-hidden="true">08•• •••• </span>
                    <input
                        type="text"
                        id="wa4Input"
                        name="wa4"
                        inputmode="numeric"
                        pattern="[0-9]{4}"
                        maxlength="4"
                        placeholder="7890"
                        autocomplete="off"
                        required
                    >
                </div>
                <small>Nomor yang didaftarkan saat servis.</small>
            </div>
        </div>

        <button type="submit" class="track-submit">
            Cek Status
            <svg viewBox="0 0 24 24">
                <path d="M5 12h14m-6-6 6 6-6 6"/>
            </svg>
        </button>

        @php($trackingError = $errors->first('tracking') ?: ($errors->first('nomor_nota') ?: $errors->first('wa4')))
        <p class="search-error track-error" role="alert" data-tracking-error @if (! $trackingError) hidden @endif>{{ $trackingError }}</p>

        <p class="track-help">Lupa nomor nota? Hubungi toko lewat WhatsApp, sebutkan nama dan tipe HP.</p>
    </form>

    {{-- CR-UJI-26: kirim tanpa muat ulang; salah nota/WA langsung tampil di bawah form. --}}
    <script @nonce>
    (function () {
        const form = document.querySelector('[data-tracking-form]');
        if (!form || !window.fetch) return;
        const error = form.querySelector('[data-tracking-error]');
        const button = form.querySelector('button[type=submit]');
        const wa = form.querySelector('[name=wa4]');
        wa.addEventListener('input', () => { wa.value = wa.value.replace(/\D+/g, '').slice(0, 4); });
        const wa4 = form.querySelector('[name=wa4]');
        const show = (text) => { error.textContent = text; error.hidden = false; };
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            error.hidden = true;
            button.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await response.json().catch(() => ({}));
                if (response.ok && data.redirect) { window.location.assign(data.redirect); return; }
                if (response.status === 429) show('Terlalu banyak percobaan. Tunggu 1 menit, lalu coba lagi.');
                else if (response.status === 419) { form.submit(); return; } // sesi kedaluwarsa → kirim biasa
                else show(data.message || 'Gagal mengecek. Coba lagi.');
                wa4.value = '';
                wa4.focus();
            } catch (e) {
                show('Koneksi bermasalah. Coba lagi.');
            } finally {
                button.disabled = false;
            }
        });
    })();
    </script>

    </div>
</section>
