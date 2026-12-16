<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @include('partials.favicon')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ganti Password | Nayla Service</title>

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
            <span class="auth-brand">
                <span class="brand-icon">N</span>
                <span>NAYLA <b>SERVICE</b></span>
            </span>
            <div class="promo-content">
                <div class="promo-label"><i data-lucide="shield-check"></i> KEAMANAN AKUN</div>
                <h1>Password baru.<br><span>Hanya kamu yang tahu.</span></h1>
                <p>Minimal {{ $minLength }} karakter, berisi huruf dan angka. Simpan baik-baik; jangan ditempel di meja toko.</p>
            </div>
            <div class="promo-footer">© 2026 Nayla Service. All rights reserved.</div>
        </section>

        <section class="auth-side">
            <div class="auth-card">
                <div class="auth-icon"><i data-lucide="key-round"></i></div>

                <p class="auth-eyebrow">{{ $forced ? 'WAJIB SEBELUM LANJUT' : 'AKUN SAYA' }}</p>
                <h2>Ganti password</h2>
                <p class="auth-description" data-forced="{{ $forced ? '1' : '0' }}">
                    @if ($forced)
                        Akun ini memakai password sementara dari Owner. Ganti dulu sebelum memakai sistem.
                    @else
                        Setelah diganti, sesi di perangkat lain akan keluar otomatis.
                    @endif
                </p>

                @if ($errors->any())
                    <div class="auth-alert error" role="alert">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('password.change.update') }}" novalidate>
                    @csrf
                    @method('PUT')

                    <div class="form-group">
                        <label for="current_password">{{ $forced ? 'Password sementara' : 'Password saat ini' }}</label>
                        <div class="input-wrap">
                            <i data-lucide="lock"></i>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password">Password baru</label>
                        <div class="input-wrap">
                            <i data-lucide="lock-keyhole"></i>
                            <input type="password" id="password" name="password" minlength="{{ $minLength }}" autocomplete="new-password" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password_confirmation">Ulangi password baru</label>
                        <div class="input-wrap">
                            <i data-lucide="lock-keyhole"></i>
                            <input type="password" id="password_confirmation" name="password_confirmation" minlength="{{ $minLength }}" autocomplete="new-password" required>
                        </div>
                    </div>

                    <button type="submit" class="auth-submit">
                        Simpan password baru
                        <i data-lucide="arrow-right"></i>
                    </button>
                </form>

                <div class="auth-divider"><span>ATAU</span></div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="customer-link" style="background:none;border:0;cursor:pointer">
                        <i data-lucide="log-out"></i> Keluar
                    </button>
                </form>
            </div>
        </section>
    </main>

    <script @nonce>
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide) lucide.createIcons();
        else window.addEventListener('load', () => window.lucide && lucide.createIcons(), { once: true });
    });
    </script>
</body>
</html>
