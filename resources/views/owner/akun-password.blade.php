{{-- Password sementara: tampil SEKALI di respons ini (no-store), tidak disimpan polos / di-flash. --}}
@extends('owner.layout')

@section('title', $title)
@section('heading', 'Akun Toko')

@section('content')

    <section class="credential-card" aria-labelledby="credential-title">
        <div>
            <span class="credential-icon"><i data-lucide="badge-check"></i></span>
        </div>
        <div>
            <h2 id="credential-title">{{ $title }}</h2>
            <p class="credential-sub">{{ $account->name }} · {{ $account->role->label() }} · {{ $account->branch?->code }} {{ $account->branch?->name }}</p>
        </div>

        <div class="credential-box">
            <div class="credential-line">
                <span>Email login</span>
                <strong>{{ $account->email }}</strong>
            </div>
            <div class="credential-line is-secret">
                <span>Password sementara</span>
                <div class="credential-secret">
                    <code data-temp-password>{{ $password }}</code>
                    <button type="button" class="copy-btn" data-copy-password aria-label="Salin password sementara">
                        <i data-lucide="copy"></i><span>Salin</span>
                    </button>
                </div>
            </div>
        </div>

        <ul class="credential-steps">
            <li><i data-lucide="send"></i><span>Berikan ke toko lewat cara yang aman: langsung atau chat pribadi, bukan grup.</span></li>
            <li><i data-lucide="key-round"></i><span>Saat login pertama, akun wajib mengganti password ini.</span></li>
            <li><i data-lucide="eye-off"></i><span>Password ini <strong>tidak bisa dilihat lagi</strong> setelah halaman ditutup. Lupa mencatat? Reset sekali lagi.</span></li>
        </ul>

        <a href="{{ route('owner.akun') }}" class="customer-btn primary" style="justify-content:center">Selesai, kembali ke Akun Toko</a>
    </section>

@endsection

@push('scripts')
<script @nonce>
document.querySelector('[data-copy-password]')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const label = button.querySelector('span');
    try {
        await navigator.clipboard.writeText(document.querySelector('[data-temp-password]').textContent.trim());
        label.textContent = 'Tersalin';
    } catch (e) {
        label.textContent = 'Salin manual';
    }
    setTimeout(() => { label.textContent = 'Salin'; }, 2000);
});
</script>
@endpush
