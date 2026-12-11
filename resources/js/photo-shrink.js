/**
 * Kecilkan foto di HP/browser sebelum diunggah (hosting: disk & RAM terbatas; sinyal toko lemah).
 *
 * Berlaku untuk semua <input type="file"> yang menerima image/jpeg. Foto besar diubah jadi JPEG
 * sisi terpanjang maks 1600px (kira-kira 200–400 KB). Bila browser gagal mengecilkan, file asli
 * dipakai dan batas ukuran di server tetap berlaku. Tambah data-no-shrink untuk mematikan.
 *
 * Listener fase capture berjalan sebelum listener halaman; setelah selesai, event change dikirim
 * ulang supaya skrip halaman (nama file, cek ukuran) melihat foto yang sudah kecil.
 */
const MAX_SIDE = 1600;
const QUALITY = 0.82;
const KEEP_BELOW = 500 * 1024;
const TYPES = ['image/jpeg', 'image/png'];
const redispatched = new WeakSet();
const pending = new WeakMap();

function wantsShrink(input) {
    return input instanceof HTMLInputElement
        && input.type === 'file'
        && !input.hasAttribute('data-no-shrink')
        && (input.accept || '').includes('image/jpeg')
        && typeof DataTransfer === 'function'
        && typeof createImageBitmap === 'function';
}

async function shrink(file) {
    if (!TYPES.includes(file.type)) {
        return file;
    }

    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
    if (scale === 1 && file.size <= KEEP_BELOW) {
        bitmap.close?.();
        return file;
    }

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff'; // PNG transparan -> latar putih di JPEG
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));
    if (!blob || blob.size >= file.size) {
        return file;
    }

    const name = file.name.replace(/\.(png|jpe?g)$/i, '') + '.jpg';
    return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified });
}

function lockForm(form, locked) {
    form?.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((button) => {
        if (locked) {
            button.dataset.shrinkWasDisabled = button.disabled ? '1' : '0';
            button.disabled = true;
        } else if (button.dataset.shrinkWasDisabled !== undefined) {
            button.disabled = button.dataset.shrinkWasDisabled === '1';
            delete button.dataset.shrinkWasDisabled;
        }
    });
}

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!wantsShrink(input) || redispatched.has(event) || !input.files?.length) {
        return;
    }

    event.stopImmediatePropagation();
    const files = Array.from(input.files);
    input.setAttribute('aria-busy', 'true');
    lockForm(input.form, true);

    const job = (async () => {
        const output = new DataTransfer();
        for (const file of files) {
            let result = file;
            try {
                result = await shrink(file);
            } catch {
                result = file;
            }
            output.items.add(result);
        }
        input.files = output.files;
    })().finally(() => {
        input.removeAttribute('aria-busy');
        lockForm(input.form, false);
        pending.delete(input);
        const again = new Event('change', { bubbles: true });
        redispatched.add(again);
        input.dispatchEvent(again);
    });

    pending.set(input, job);
}, true);

// Jaga-jaga: kirim form ditahan sampai foto selesai dikecilkan.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    const jobs = Array.from(form.querySelectorAll('input[type="file"]'))
        .map((input) => pending.get(input))
        .filter(Boolean);
    if (jobs.length === 0) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    Promise.allSettled(jobs).then(() => form.requestSubmit(submitter ?? undefined));
}, true);
