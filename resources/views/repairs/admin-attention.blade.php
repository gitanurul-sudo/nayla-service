@if ($awaitingCount > 0 || $extraDamageCount > 0)
    <a href="{{ route('admin.perbaikan') }}" class="customer-alert" role="status" style="display:block;text-decoration:none" data-repair-attention>
        <strong>Perlu tindakan perbaikan:</strong>
        {{ $awaitingCount }} menunggu cek Admin · {{ $extraDamageCount }} laporan kerusakan tambahan →
    </a>
@endif
