{{-- Keamanan akun Owner (Slice 11A). --}}
@extends('owner.layout')

@section('title', 'Keamanan')
@section('heading', 'Keamanan')

@section('content')

    <header class="owner-head">
        <div>
            <p>Login Owner memakai password + kode 6 angka dari aplikasi Authenticator di HP.</p>
        </div>
    </header>

    <div class="security-grid">
        <section class="owner-panel" aria-labelledby="twofa-status">
            <div class="owner-panel-head">
                <h3 id="twofa-status">Verifikasi 2 langkah</h3>
                <span class="pill is-success">Aktif</span>
            </div>
            <div class="security-body">
            <dl class="security-list">
                <div><dt>Dipasang</dt><dd>{{ $enabledAt?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd></div>
                <div>
                    <dt>Kode cadangan tersisa</dt>
                    <dd data-recovery-remaining>
                        @if ($remaining <= 2)
                            <span class="pill is-warning no-dot">{{ $remaining }} dari 8</span>
                        @else
                            {{ $remaining }} dari 8
                        @endif
                    </dd>
                </div>
            </dl>
            </div>
            <p class="owner-note">HP hilang dan kode cadangan habis? 2FA bisa di-reset dari server (<code>nayla:two-factor-reset</code>), lalu dipasang ulang saat login.</p>
        </section>

        <section class="owner-panel" aria-labelledby="twofa-codes">
            <div class="owner-panel-head">
                <h3 id="twofa-codes">Buat ulang kode cadangan</h3>
            </div>
            <div class="security-body">
            <p class="security-text">Kode lama langsung tidak berlaku. Pakai ini kalau kode cadangan hilang atau tinggal sedikit.</p>

            @if ($errors->default->any())
                <div class="owner-error" role="alert">{{ $errors->default->first() }}</div>
            @endif

            <form method="POST" action="{{ route('owner.keamanan.kode') }}" class="security-form">
                @csrf
                <label for="current_password">Password kamu</label>
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                <button type="submit" class="customer-btn primary">
                    <i data-lucide="refresh-cw"></i><span>Buat 8 kode baru</span>
                </button>
            </form>
            </div>
        </section>

        <section class="owner-panel security-wide" aria-labelledby="active-sessions" data-sessions>
            <div class="owner-panel-head">
                <h3 id="active-sessions">Perangkat yang sedang login</h3>
                <span class="pill no-dot">{{ count($sessions) }} perangkat</span>
            </div>
            <div class="security-body security-split">
            <div>
            @if ($sessions === [])
                <p class="security-text">Daftar perangkat hanya tersedia di server.</p>
            @else
                <ul class="session-list">
                    @foreach ($sessions as $session)
                        <li @class(['is-current' => $session['current']])>
                            <i data-lucide="{{ preg_match('/Android|iPhone|iPad/', $session['device']) ? 'smartphone' : 'laptop' }}" aria-hidden="true"></i>
                            <div>
                                <strong>{{ $session['device'] }}</strong>
                                <small>{{ $session['ip'] ?? 'IP tidak diketahui' }} · {{ $session['current'] ? 'sedang dipakai' : 'aktif '.$session['last_active']->locale('id')->diffForHumans() }}</small>
                            </div>
                            @if ($session['current'])<span class="pill is-success no-dot">perangkat ini</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
            </div>
            <div class="security-side">
            <p class="security-text">Ada perangkat yang tidak dikenal, atau HP hilang? Keluarkan semua perangkat lain. Perangkat ini tetap masuk.</p>

            @if ($errors->sessions->any())
                <div class="owner-error" role="alert">{{ $errors->sessions->first() }}</div>
            @endif

            <form method="POST" action="{{ route('owner.keamanan.sesi') }}" class="security-form" data-confirm="Keluarkan semua perangkat lain dari akun Owner?">
                @csrf
                <label for="sessions_password">Password kamu</label>
                <input type="password" id="sessions_password" name="current_password" autocomplete="current-password" required>
                <button type="submit" class="customer-btn">
                    <i data-lucide="log-out"></i><span>Keluarkan perangkat lain</span>
                </button>
            </form>
            </div>
            </div>
        </section>

        <section class="owner-panel security-wide" aria-labelledby="twofa-reset">
            <div class="owner-panel-head">
                <h3 id="twofa-reset">Atur ulang 2FA</h3>
            </div>
            <div class="security-body security-split">
            <p class="security-text">Ganti ke QR baru, misalnya supaya bisa dipasang di dua HP sekaligus. Setelah ini kamu langsung diminta scan QR baru; kode lama di aplikasi tidak berlaku lagi.</p>
            <div class="security-side">

            @if ($errors->reset->any())
                <div class="owner-error" role="alert">{{ $errors->reset->first() }}</div>
            @endif

            <form method="POST" action="{{ route('owner.keamanan.reset') }}" class="security-form" data-confirm="Atur ulang 2FA? Kode di aplikasi authenticator yang sekarang tidak akan berlaku lagi.">
                @csrf
                <label for="reset_password">Password kamu</label>
                <input type="password" id="reset_password" name="current_password" autocomplete="current-password" required>
                <label for="reset_code">Kode 2FA saat ini (6 digit) atau kode cadangan</label>
                <input type="text" id="reset_code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
                <button type="submit" class="customer-btn">
                    <i data-lucide="rotate-ccw"></i><span>Atur ulang 2FA</span>
                </button>
            </form>
            </div>
            </div>
        </section>
    </div>

@endsection
