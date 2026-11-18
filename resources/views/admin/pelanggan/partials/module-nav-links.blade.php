{{-- Tautan navigasi generik dari modul lain (disuntikkan View Composer). Customers tidak menyebut route modul lain (AR-2). --}}
@foreach ($links as $link)
    <a href="{{ $link['url'] }}" class="nav-item">
        <i data-lucide="{{ $link['icon'] }}" class="nav-icon"></i>
        <span>{{ $link['label'] }}</span>
    </a>

@endforeach
