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
    <form class="search-card" method="POST" action="{{ route('customer.status.cek') }}" novalidate data-tracking-form>
        @csrf

        <label for="orderInput">Nomor Nota</label>
        <div class="search-row">
            <input
                type="text"
                id="orderInput"
                name="nomor_nota"
                value="{{ old('nomor_nota') }}"
                placeholder="Contoh: NS01-2612-0001"
                maxlength="30"
                autocomplete="off"
                autocapitalize="characters"
                required
            >
        </div>

        <label for="wa4Input" style="margin-top:12px">4 Digit Terakhir Nomor WhatsApp</label>
        <div class="search-row">
            <input
                type="text"
                id="wa4Input"
                name="wa4"
                inputmode="numeric"
                pattern="[0-9]{4}"
                maxlength="4"
                placeholder="Contoh: 7890"
                autocomplete="off"
                required
            >

            <button type="submit">
                Cek Status
                <svg viewBox="0 0 24 24">
                    <path d="M5 12h14m-6-6 6 6-6 6"/>
                </svg>
            </button>
        </div>

        <small>
            Nomor nota tertera di bukti penerimaan servis. Butuh bantuan? Hubungi toko lewat WhatsApp.
        </small>

        @php($trackingError = $errors->first('tracking') ?: ($errors->first('nomor_nota') ?: $errors->first('wa4')))
        <p class="search-error" role="alert" data-tracking-error @if (! $trackingError) hidden @endif>{{ $trackingError }}</p>
    </form>

    {{-- CR-UJI-26: kirim tanpa muat ulang; salah nota/WA langsung tampil di bawah form. --}}
    <script @nonce>
    (function () {
        const form = document.querySelector('[data-tracking-form]');
        if (!form || !window.fetch) return;
        const error = form.querySelector('[data-tracking-error]');
        const button = form.querySelector('button[type=submit]');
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
