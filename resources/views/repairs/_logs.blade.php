@if ($repairLogs->isNotEmpty())
    @php($tzL = config('orders.number_timezone'))
    <p class="field-label" style="margin-top:16px">JEJAK PERBAIKAN</p>
    <table class="history-table">
        <thead><tr><th>Waktu</th><th>Kejadian</th><th>Catatan</th><th>Oleh</th></tr></thead>
        <tbody>
            @foreach ($repairLogs as $log)
                <tr>
                    <td>{{ $log->created_at->copy()->setTimezone($tzL)->locale('id')->translatedFormat('j M, H:i') }}</td>
                    <td>{{ $log->label() }}</td>
                    <td>{{ $log->note ?? '—' }}</td>
                    <td>{{ $log->creator->name }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
