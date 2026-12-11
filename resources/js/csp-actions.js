/**
 * Pengganti handler inline (onclick/onsubmit) agar lolos CSP ketat (follow-up 11A).
 *
 * - data-confirm="Pesan"  pada <form> atau tombol submit: minta konfirmasi; batal = form tidak dikirim.
 * - data-reload-after="800" pada <form>: muat ulang halaman setelah form dikirim (form target _blank).
 * - data-print pada tombol: buka dialog cetak.
 * - Foto dikecilkan otomatis sebelum diunggah (photo-shrink.js).
 */
import './photo-shrink.js';

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const message = event.submitter?.dataset.confirm ?? form.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        // Fase capture: handler lain (mis. kunci tombol anti klik ganda) tidak ikut jalan.
        event.stopImmediatePropagation();
        return;
    }

    const delay = Number(form.dataset.reloadAfter);
    if (delay > 0) {
        window.setTimeout(() => window.location.reload(), delay);
    }
}, true);

document.addEventListener('click', (event) => {
    if (event.target instanceof Element && event.target.closest('[data-print]')) {
        window.print();
    }
});
