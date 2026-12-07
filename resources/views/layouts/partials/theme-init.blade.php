{{--
    Pasang tema sebelum CSS dimuat agar tidak berkedip. Pilihan tombol (localStorage) menang;
    tanpa pilihan → ikut setelan perangkat (prefers-color-scheme).
--}}
<script @nonce>
(function () {
    var stored = null;
    try { stored = localStorage.getItem('nayla-theme'); } catch (e) {}
    var theme = stored === 'light' || stored === 'dark'
        ? stored
        : (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
    document.documentElement.setAttribute('data-theme', theme);
})();
</script>
