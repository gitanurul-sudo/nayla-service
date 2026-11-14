{{--
    Tombol Logout staf (Admin dan Teknisi).
    POST + CSRF ke route('logout'); diletakkan di ujung footer sidebar.
    Gaya mewarisi warna teks sidebar agar menyatu dengan desain yang ada.
--}}
<form method="POST" action="{{ route('logout') }}" class="staff-logout-form">
    @csrf
    <button type="submit" class="staff-logout-btn" aria-label="Keluar" title="Keluar">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
            <path d="m16 17 5-5-5-5"/>
            <path d="M21 12H9"/>
        </svg>
    </button>
</form>

@once
    <style>
        .staff-logout-form {
            margin-left: auto;
        }

        .staff-logout-btn {
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            padding: 0;
            border: 1px solid transparent;
            border-radius: 8px;
            background: transparent;
            color: inherit;
            opacity: 0.6;
            cursor: pointer;
            transition: opacity 0.2s ease, border-color 0.2s ease;
        }

        .staff-logout-btn:hover,
        .staff-logout-btn:focus-visible {
            opacity: 1;
            border-color: currentColor;
            outline: none;
        }

        .staff-logout-btn svg {
            width: 16px;
            height: 16px;
        }
    </style>
@endonce
