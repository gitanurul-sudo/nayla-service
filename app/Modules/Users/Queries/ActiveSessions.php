<?php

namespace App\Modules\Users\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Perangkat yang sedang login untuk satu akun, dari tabel sesi (SESSION_DRIVER=database).
 * Hanya kolom ringkas yang dibaca; isi sesi (payload) tidak pernah disentuh.
 */
class ActiveSessions
{
    /**
     * @return list<array{handle: string, device: string, ip: ?string, last_active: CarbonImmutable, current: bool}>
     */
    public function forUser(int $userId, ?string $currentSessionId): array
    {
        return $this->forUsers([$userId], $currentSessionId)[$userId] ?? [];
    }

    /**
     * Sesi aktif beberapa akun sekaligus, dikelompokkan per user_id. ID sesi tidak pernah dikirim ke
     * halaman: tiap baris diberi "handle" HMAC agar bisa dipilih untuk dikeluarkan.
     *
     * @param  list<int>  $userIds
     * @return array<int, list<array{handle: string, device: string, ip: ?string, last_active: CarbonImmutable, current: bool}>>
     */
    public function forUsers(array $userIds, ?string $currentSessionId = null): array
    {
        if ($userIds === [] || ! $this->enabled()) {
            return [];
        }

        return $this->table()
            ->whereIn('user_id', $userIds)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')
            ->limit(200)
            ->get(['id', 'user_id', 'ip_address', 'user_agent', 'last_activity'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->take(20)->map(fn ($row) => [
                'handle' => self::handle((string) $row->id),
                'device' => self::describe((string) $row->user_agent),
                'ip' => $row->ip_address,
                'last_active' => CarbonImmutable::createFromTimestamp((int) $row->last_activity),
                'current' => $currentSessionId !== null && hash_equals((string) $row->id, $currentSessionId),
            ])->values()->all())
            ->all();
    }

    /** Hapus satu sesi milik akun ini berdasarkan handle. False bila tidak ditemukan (sudah habis). */
    public function endByHandle(int $userId, string $handle): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        foreach ($this->table()->where('user_id', $userId)->pluck('id') as $id) {
            if (hash_equals(self::handle((string) $id), $handle)) {
                return $this->table()->where('id', $id)->delete() > 0;
            }
        }

        return false;
    }

    /** Hapus sesi lain milik akun ini (sesi yang sedang dipakai tetap). */
    public function endOthers(int $userId, string $currentSessionId): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        return $this->table()->where('user_id', $userId)->where('id', '!=', $currentSessionId)->delete();
    }

    public static function handle(string $sessionId): string
    {
        return substr(hash_hmac('sha256', 'session-handle|'.$sessionId, (string) config('app.key')), 0, 32);
    }

    private function enabled(): bool
    {
        return config('session.driver') === 'database';
    }

    private function table(): Builder
    {
        return DB::table((string) config('session.table', 'sessions'));
    }

    /** "Chrome · Android", "Safari · iPhone", "Edge · Windows". */
    public static function describe(string $agent): string
    {
        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        $browser = match (true) {
            str_contains($agent, 'Edg/') || str_contains($agent, 'EdgA/') || str_contains($agent, 'EdgiOS/') => 'Edge',
            str_contains($agent, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
            str_contains($agent, 'CriOS/') || str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        $parts = array_filter([$browser, $system]);

        return $parts === [] ? 'Perangkat tidak dikenal' : implode(' · ', $parts);
    }
}
