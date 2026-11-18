
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konsultasi | Nayla Service</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/admin-dashboard.css', 'resources/css/admin-konsultasi.css'])
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head>
<body>
<div class="admin-layout">
    <aside class="sidebar" id="sidebar">
        <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
            <span class="brand-logo">N</span><span class="brand-name">NAYLA <em>SERVICE</em></span>
        </a>
        <div class="sidebar-content">
            <p class="sidebar-label">ADMIN CONSOLE</p>
            <nav class="sidebar-nav">
                <a href="{{ route('admin.dashboard') }}" class="nav-item"><i data-lucide="layout-grid" class="nav-icon"></i><span>Dashboard</span></a>
                <a href="{{ route('admin.pesanan') }}" class="nav-item"><i data-lucide="file-text" class="nav-icon"></i><span>Pesanan</span><span class="nav-count">5</span></a>
                <a href="{{ url('/admin/konsultasi') }}" class="nav-item active" aria-current="page"><i data-lucide="message-square" class="nav-icon"></i><span>Konsultasi</span></a>
                <a href="{{ route('admin.update-status') }}" class="nav-item"><i data-lucide="refresh-cw" class="nav-icon"></i><span>Update Status</span></a>
                <a href="{{ route('admin.pelanggan') }}" class="nav-item"><i data-lucide="users-round" class="nav-icon"></i><span>Pelanggan</span></a>
                <a href="{{ route('admin.kategori-layanan') }}" class="nav-item"><i data-lucide="tags" class="nav-icon"></i><span>Kategori Layanan</span></a>
                <a href="{{ route('admin.laporan') }}" class="nav-item"><i data-lucide="chart-no-axes-column" class="nav-icon"></i><span>Laporan</span></a>
            </nav>
        </div>
        <div class="sidebar-footer"><span class="admin-avatar">{{ auth()->user()->initials() }}</span><div class="admin-identity"><strong>{{ auth()->user()->name }}</strong><span>Administrator</span></div>@include('partials.staff-logout')</div>
    </aside>
    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left"><button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="Buka menu" aria-expanded="false"><i data-lucide="menu"></i></button><div><p class="top-date" id="currentTopDate"></p><h1>Konsultasi</h1></div></div>
            <span class="profile-avatar">{{ auth()->user()->initials() }}</span>
        </header>
        <main class="consult-page">
            <section class="consult-intro">
                <div><p class="consult-eyebrow">KELOLA KONSULTASI</p><h2>Konsultasi</h2><p>Kelola konsultasi customer yang masuk dari website.</p></div>
                <div class="consult-source"><i data-lucide="laptop"></i><span>Dari Form Konsultasi Website</span></div>
            </section>
            <section class="consult-stats" aria-label="Ringkasan konsultasi">
                <article class="consult-stat"><span class="consult-stat-icon"><i data-lucide="message-square"></i></span><div><p>Konsultasi Masuk</p><strong id="totalCount">0</strong></div></article>
                <article class="consult-stat"><span class="consult-stat-icon"><i data-lucide="clock-3"></i></span><div><p>Belum Dihubungi</p><strong id="pendingCount">0</strong></div></article>
                <article class="consult-stat"><span class="consult-stat-icon is-green"><i data-lucide="phone"></i></span><div><p>Sudah Dihubungi</p><strong id="doneCount">0</strong></div></article>
            </section>
            <section class="consult-workspace">
                <article class="consult-panel consult-list">
                    <div class="consult-panel-title"><h3>Daftar Konsultasi</h3><p>Semua data konsultasi yang masuk dari form di website.</p></div>
                    <div class="consult-filters">
                        <label class="consult-search"><i data-lucide="search"></i><input id="searchInput" type="search" placeholder="Cari nama, no. WA, atau perangkat..." aria-label="Cari konsultasi"></label>
                        <select id="statusFilter" aria-label="Filter status"><option value="all">Semua Status</option><option value="belum">Belum Dihubungi</option><option value="sudah">Sudah Dihubungi</option></select>
                        <input id="dateFilter" type="date" aria-label="Filter tanggal" title="Semua tanggal jika kosong">
                        <button type="button" id="resetFilter" class="consult-filter-button"><i data-lucide="list-filter"></i><span>Reset</span></button>
                    </div>
                    <div class="consult-table-wrap"><table class="consult-table"><thead><tr><th>KD KONSULTASI</th><th>PELANGGAN</th><th>WHATSAPP</th><th>PERANGKAT</th><th>KELUHAN</th><th>TANGGAL</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody id="consultationRows"></tbody></table></div>
                    <p id="emptyMessage" class="consult-empty" hidden>Tidak ada konsultasi yang sesuai dengan filter.</p>
                </article>
                <article class="consult-panel consult-detail">
                    <div class="consult-detail-heading"><span class="consult-detail-icon"><i data-lucide="info"></i></span><div><h3>Detail Konsultasi</h3><p>Data ini berasal dari form konsultasi di website.</p></div></div>
                    <div class="consult-detail-row"><span><i data-lucide="hash"></i> KD Konsultasi</span><strong id="detailId"></strong></div>
                    <div class="consult-detail-row"><span><i data-lucide="user-round"></i> Nama</span><strong id="detailName"></strong></div>
                    <div class="consult-detail-row"><span><i data-lucide="message-circle"></i> WhatsApp</span><strong id="detailPhone"></strong></div>
                    <div class="consult-detail-row"><span><i data-lucide="smartphone"></i> Perangkat</span><strong id="detailDevice"></strong></div>
                    <div class="consult-detail-description"><label><i data-lucide="file-text"></i> Deskripsi Masalah</label><p id="detailProblem"></p></div>
                    <div class="consult-detail-photos"><label><i data-lucide="image"></i> Lampiran Foto</label><div id="photoContainer" class="consult-photos"></div></div>
                    <div class="consult-detail-status"><span><i data-lucide="flag"></i> Status</span><span id="detailStatus"></span></div>
                    <button type="button" id="whatsappButton" class="consult-wa-button"><i data-lucide="message-circle"></i><span id="whatsappButtonLabel">Hubungi via WhatsApp</span><i id="whatsappButtonArrow" data-lucide="arrow-right"></i></button>
                </article>
            </section>
        </main>
    </div>
</div>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const initial = [
        {id:'KS-241109-01',name:'Dinda Aulia',phone:'0812 3456 8890',device:'iPhone 13 Pro',problem:'Layar berkedip dan touch kadang tidak responsif.',date:'2024-11-18',time:'09:24',status:'belum',photo:null},
        {id:'KS-241109-02',name:'Rafi Maulana',phone:'0813 9876 1122',device:'Samsung S23',problem:'Baterai cepat habis, padahal penggunaan normal.',date:'2024-11-18',time:'08:57',status:'sudah',photo:null},
        {id:'KS-241108-01',name:'Salsa Putri',phone:'0812 6677 9900',device:'iPhone 11',problem:'Kamera belakang blur dan tidak bisa fokus.',date:'2024-11-17',time:'16:43',status:'sudah',photo:null},
        {id:'KS-241108-02',name:'Kevin Wijaya',phone:'0857 1122 3344',device:'Xiaomi 13T',problem:'Port charging longgar, kadang tidak mengisi daya.',date:'2024-11-17',time:'14:20',status:'sudah',photo:null},
        {id:'KS-241107-01',name:'Arga Pratama',phone:'0819 2233 4455',device:'Oppo Reno 10',problem:'Layar retak dan ingin tanya biaya penggantian.',date:'2024-11-16',time:'11:08',status:'belum',photo:null}
    ];
    const storageKey = 'nayla-admin-consultation-status-v1';
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(storageKey) || '{}') || {}; } catch (_) { saved = {}; }
    const data = initial.map(item => ({...item, status: saved[item.id] === 'sudah' ? 'sudah' : item.status}));
    let selectedId = data[0].id;
    const el = id => document.getElementById(id);
    const safe = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','"':'&quot;',"'":'&#39;'}[ch]));
    const dateLabel = date => new Intl.DateTimeFormat('id-ID', {day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}).format(new Date(date+'T12:00:00Z'));
    const badge = status => `<span class="consult-badge ${status}"><span class="consult-dot"></span>${status === 'belum' ? 'Belum Dihubungi' : 'Sudah Dihubungi'}</span>`;
    const icons = () => { if (window.lucide) window.lucide.createIcons(); };
    const topDate = el('currentTopDate');
    if (topDate) topDate.textContent = new Intl.DateTimeFormat('id-ID', {weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date()).toUpperCase();

    function renderDetail() {
        const item = data.find(row => row.id === selectedId);
        if (!item) return;
        el('detailId').textContent = item.id;
        el('detailName').textContent = item.name;
        el('detailPhone').textContent = item.phone;
        el('detailDevice').textContent = item.device;
        el('detailProblem').textContent = item.problem;
        el('detailStatus').innerHTML = badge(item.status);
        el('photoContainer').replaceChildren();
        if (item.photo) {
            const img = document.createElement('img'); img.src = item.photo; img.alt = 'Lampiran konsultasi'; el('photoContainer').append(img);
        } else {
            const empty = document.createElement('div'); empty.className = 'consult-photo-empty'; empty.textContent = 'Tidak ada lampiran foto'; el('photoContainer').append(empty);
        }
        el('whatsappButton').classList.toggle('is-contacted', item.status === 'sudah');
        el('whatsappButtonLabel').textContent = item.status === 'belum' ? 'Hubungi via WhatsApp' : 'Lihat Pesan di WhatsApp';
        el('whatsappButtonArrow').setAttribute('data-lucide', item.status === 'belum' ? 'arrow-right' : 'external-link');
        icons();
    }
    function render() {
        const search = el('searchInput').value.trim().toLowerCase();
        const status = el('statusFilter').value;
        const date = el('dateFilter').value;
        const filtered = data.filter(item =>
            [item.id,item.name,item.phone,item.device,item.problem].some(value => value.toLowerCase().includes(search)) &&
            (status === 'all' || item.status === status) && (!date || item.date === date)
        );
        el('totalCount').textContent = data.length;
        el('pendingCount').textContent = data.filter(item => item.status === 'belum').length;
        el('doneCount').textContent = data.filter(item => item.status === 'sudah').length;
        el('consultationRows').innerHTML = filtered.map(item => `
            <tr data-id="${safe(item.id)}" class="${item.id === selectedId ? 'is-selected' : ''}" tabindex="0" aria-label="Detail konsultasi ${safe(item.name)}">
                <td class="consult-id">${safe(item.id)}</td><td class="consult-name">${safe(item.name)}</td><td>${safe(item.phone)}</td><td>${safe(item.device)}</td>
                <td><span class="consult-truncate" title="${safe(item.problem)}">${safe(item.problem)}</span></td>
                <td>${dateLabel(item.date)}<span class="consult-time">${safe(item.time)}</span></td><td>${badge(item.status)}</td>
                <td><button type="button" class="consult-row-action ${item.status === 'belum' ? 'is-pending' : ''}" data-action="${item.status === 'belum' ? 'contact' : 'detail'}" data-id="${safe(item.id)}">${item.status === 'belum' ? '<i data-lucide="message-circle"></i> Hubungi WA' : 'Lihat Detail <i data-lucide="arrow-right"></i>'}</button></td>
            </tr>`).join('');
        el('emptyMessage').hidden = filtered.length > 0;
        renderDetail();
        icons();
    }
    function contact() {
        const item = data.find(row => row.id === selectedId);
        if (!item) return;
        let number = item.phone.replace(/\D/g,'');
        if (number.startsWith('0')) number = '62' + number.slice(1);
        const newTab = window.open('https://wa.me/' + number, '_blank');
        if (!newTab) { alert('Izinkan pop-up untuk membuka WhatsApp. Status belum diubah.'); return; }
        try { newTab.opener = null; } catch (_) {}
        if (item.status === 'belum') {
            item.status = 'sudah'; saved[item.id] = 'sudah';
            try { localStorage.setItem(storageKey, JSON.stringify(saved)); } catch (_) {}
            render();
        }
    }
    el('consultationRows').addEventListener('click', event => {
        const row = event.target.closest('tr[data-id]');
        if (!row) return;
        selectedId = row.dataset.id;
        const action = event.target.closest('button[data-action]')?.dataset.action;
        render();
        if (action === 'contact') contact();
    });
    el('consultationRows').addEventListener('keydown', event => {
        if (event.target.matches('tr[data-id]') && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault(); selectedId = event.target.dataset.id; render();
        }
    });
    el('whatsappButton').addEventListener('click', contact);
    ['searchInput','statusFilter','dateFilter'].forEach(id => el(id).addEventListener('input', render));
    el('resetFilter').addEventListener('click', () => {el('searchInput').value='';el('statusFilter').value='all';el('dateFilter').value='';render();});
    const sidebar = el('sidebar'); const overlay = el('sidebarOverlay'); const mobile = el('mobileMenuBtn');
    const setMenu = open => {sidebar.classList.toggle('open',open);overlay.classList.toggle('show',open);mobile.setAttribute('aria-expanded',String(open));};
    mobile.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
    overlay.addEventListener('click', () => setMenu(false));
    document.addEventListener('keydown', event => {if(event.key==='Escape')setMenu(false);});
    render();
});
</script>
</body>
</html>