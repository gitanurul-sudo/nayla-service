{{-- Kode cadangan 2FA: tampil SEKALI di respons POST (no-store); tidak disimpan polos. --}}
<div class="recovery-box">
    <ol class="recovery-grid" data-recovery-codes>
        @foreach ($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
    </ol>
    <button type="button" class="copy-btn" data-copy-recovery aria-label="Salin semua kode cadangan">
        <i data-lucide="copy"></i><span>Salin semua</span>
    </button>
</div>
<ul class="recovery-notes">
    <li>Tiap kode hanya bisa dipakai <strong>sekali</strong>, saat HP tidak ada.</li>
    <li>Simpan di tempat aman (catatan terkunci / kertas di rumah), bukan di HP yang sama.</li>
    <li>Kode ini <strong>tidak bisa dilihat lagi</strong> setelah halaman ditutup.</li>
</ul>
<script @nonce>
document.querySelector('[data-copy-recovery]')?.addEventListener('click', async (event) => {
    const label = event.currentTarget.querySelector('span');
    const text = [...document.querySelectorAll('[data-recovery-codes] code')].map((el) => el.textContent.trim()).join('\n');
    try {
        await navigator.clipboard.writeText(text);
        label.textContent = 'Tersalin';
    } catch (e) {
        label.textContent = 'Salin manual';
    }
    setTimeout(() => { label.textContent = 'Salin semua'; }, 2000);
});
</script>
