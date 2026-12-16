<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Staf | Nayla Service</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite('resources/css/auth.css')
    <script src="{{ asset('vendor/lucide/lucide-0.468.0.min.js') }}" defer></script>
    @vite('resources/js/csp-actions.js')
</head>
<body>
    <main class="auth-layout">
        <section class="auth-promo">
            <a href="{{ url('/') }}" class="auth-brand">
                <span class="brand-icon">N</span>
                <span>NAYLA <b>SERVICE</b></span>
            </a>

            <div class="promo-content">
                <div class="promo-label">
                    <i data-lucide="shield-check"></i>
                    STAFF MANAGEMENT SYSTEM
                </div>

                <h1>
                    Kelola layanan.<br>
                    <span>Lebih mudah.</span>
                </h1>

                <p>
                    Satu sistem untuk mengelola pesanan,
                    memantau progres perbaikan, dan
                    meningkatkan pelayanan Nayla Service.
                </p>

                <div class="promo-features">
                    <div><i data-lucide="check-circle-2"></i> Monitoring pesanan</div>
                    <div><i data-lucide="check-circle-2"></i> Pengelolaan status servis</div>
                    <div><i data-lucide="check-circle-2"></i> Dashboard Admin dan Teknisi</div>
                </div>
            </div>

            <div class="promo-footer">
                © 2026 Nayla Service. All rights reserved.
            </div>
        </section>

        <section class="auth-side">
            <div class="auth-card">
                <div class="auth-icon">
                    <i data-lucide="lock-keyhole"></i>
                </div>

                <p class="auth-eyebrow">WELCOME BACK</p>
                <h2>Masuk ke akun Anda</h2>
                <p class="auth-description">
                    Masukkan informasi akun untuk melanjutkan
                    ke dashboard Nayla Service.
                </p>

                <div id="registerNotice" class="auth-alert success" hidden>
                    <i data-lucide="check-circle-2"></i>
                    Pendaftaran berhasil. Silakan masuk ke akun Anda.
                </div>

                <div id="loginError" class="auth-alert error" @unless ($errors->any()) hidden @endunless>{{ $errors->first() }}</div>

                <form id="loginForm" method="POST" action="{{ route('login.attempt') }}" novalidate>
                    @csrf

                    <div class="form-group">
                        <label for="loginEmail">Alamat Email</label>
                        <div class="input-wrap">
                            <i data-lucide="mail"></i>
                            <input type="email" id="loginEmail" name="email"
                                   value="{{ old('email') }}"
                                   placeholder="nama@email.com"
                                   autocomplete="email" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="loginPassword">Password</label>
                        <div class="input-wrap">
                            <i data-lucide="lock"></i>
                            <input type="password" id="loginPassword" name="password"
                                   placeholder="Masukkan password"
                                   autocomplete="current-password" required>
                            <button type="button" class="password-toggle"
                                    data-toggle-password="loginPassword"
                                    aria-label="Tampilkan password">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-options">
                        <label class="remember-me">
                            <input type="checkbox" id="rememberMe" name="remember" value="1" @checked(old('remember'))>
                            <span>Ingat saya di perangkat ini (30 hari)</span>
                        </label>
                        <p class="remember-hint">Untuk PC/HP toko yang terkunci. Akun Owner selalu login ulang.</p>
                    </div>

                    <button type="submit" class="auth-submit">
                        Masuk ke Dashboard
                        <i data-lucide="arrow-right"></i>
                    </button>
                </form>

                <div class="auth-divider"><span>ATAU</span></div>

                <a href="{{ url('/') }}" class="customer-link">
                    <i data-lucide="house"></i>
                    Kembali ke Beranda
                </a>
            </div>
        </section>
    </main>

    <script @nonce>
    document.addEventListener('DOMContentLoaded', () => {
        const $ = id => document.getElementById(id);

        function initializeIcons() {
            if (window.lucide) lucide.createIcons();
        }

        if (window.lucide) initializeIcons();
        else window.addEventListener('load', initializeIcons, { once: true });

        document.querySelectorAll('[data-toggle-password]').forEach(button => {
            button.addEventListener('click', () => {
                const input = $(button.dataset.togglePassword);
                const visible = input.type === 'password';

                input.type = visible ? 'text' : 'password';
                button.setAttribute('aria-label',
                    visible ? 'Sembunyikan password' : 'Tampilkan password');
                button.innerHTML = visible
                    ? '<i data-lucide="eye-off"></i>'
                    : '<i data-lucide="eye"></i>';
                initializeIcons();
            });
        });

        const remembered = localStorage.getItem('nayla-remember-email');
        if (remembered && !$('loginEmail').value) {
            $('loginEmail').value = remembered;
            $('rememberMe').checked = true;
        }

        const params = new URLSearchParams(window.location.search);

        $('registerNotice').hidden = params.get('registered') !== '1';

        // Validasi ringan di browser; autentikasi dan role diperiksa di server.
        $('loginForm').addEventListener('submit', event => {
            const email = $('loginEmail').value.trim();
            const password = $('loginPassword').value;
            const error = $('loginError');

            error.hidden = true;

            if (!email || !password) {
                event.preventDefault();
                error.textContent = 'Lengkapi email dan password.';
                error.hidden = false;
                return;
            }

            if (!$('loginEmail').checkValidity()) {
                event.preventDefault();
                error.textContent = 'Format alamat email tidak valid.';
                error.hidden = false;
                return;
            }

            // "Ingat email saya" hanya menyimpan email (bukan password) di browser ini.
            if ($('rememberMe').checked) {
                localStorage.setItem('nayla-remember-email', email);
            } else {
                localStorage.removeItem('nayla-remember-email');
            }
        });
    });
    </script>
</body>
</html>