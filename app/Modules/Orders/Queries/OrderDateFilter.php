<?php

namespace App\Modules\Orders\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Filter tanggal diterima di daftar pesanan admin (CR-UJI-15). Hari kalender Asia/Jakarta,
 * rentang UTC setengah-terbuka [start, end). Bawaan "semua": pesanan lama yang belum selesai
 * tidak boleh hilang dari antrean kerja.
 */
final class OrderDateFilter
{
    public const PRESETS = [
        'semua' => 'Semua',
        'hari_ini' => 'Hari Ini',
        'kemarin' => 'Kemarin',
        '7_hari' => '7 Hari',
        '30_hari' => '30 Hari',
    ];

    public const MAX_RANGE_DAYS = 731;

    private function __construct(
        public readonly string $preset,
        public readonly ?CarbonImmutable $from = null,
        public readonly ?CarbonImmutable $to = null,
    ) {}

    /**
     * @param  string  $default  preset bila tidak/salah diisi (Dashboard Teknisi: 7_hari).
     * @param  list<string>|null  $allowed  preset yang boleh (null = semua PRESETS).
     */
    public static function fromRequest(Request $request, string $default = 'semua', ?array $allowed = null): self
    {
        $allowed ??= array_keys(self::PRESETS);
        $preset = (string) $request->query('periode', $default);
        $preset = $preset === 'rentang' || in_array($preset, $allowed, true) ? $preset : $default;
        $today = CarbonImmutable::now(self::timezone())->startOfDay();

        if ($preset === 'rentang') {
            $from = self::date($request->query('dari'));
            $to = self::date($request->query('sampai'));
            if ($from !== null && $to !== null && $from->lte($to) && $from->diffInDays($to) < self::MAX_RANGE_DAYS) {
                return new self('rentang', $from, $to);
            }
            $preset = $default; // rentang tidak valid → bawaan halaman
        }

        return match ($preset) {
            'hari_ini' => new self($preset, $today, $today),
            'kemarin' => new self($preset, $today->subDay(), $today->subDay()),
            '7_hari' => new self($preset, $today->subDays(6), $today),
            '30_hari' => new self($preset, $today->subDays(29), $today),
            default => new self('semua'),
        };
    }

    public function isAll(): bool
    {
        return $this->from === null;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    public function utcRange(): ?array
    {
        return $this->isAll() ? null : [$this->from->utc(), $this->to->addDay()->utc()];
    }

    public function label(): string
    {
        if ($this->isAll()) {
            return 'semua tanggal';
        }
        $fmt = fn (CarbonImmutable $d) => $d->locale('id')->translatedFormat('j M Y');

        return $this->from->eq($this->to) ? $fmt($this->from) : $fmt($this->from).' – '.$fmt($this->to);
    }

    /**
     * Saring koleksi pesanan menurut tanggal diterima (created_at).
     *
     * @template T of \Illuminate\Support\Collection
     *
     * @param  T  $orders
     * @return T
     */
    public function filterReceived($orders)
    {
        $range = $this->utcRange();

        return $range === null ? $orders->values() : $orders->filter(fn ($order) => $order->created_at->gte($range[0]) && $order->created_at->lt($range[1]))->values();
    }

    /** Jumlah hari dalam rentang (null untuk semua tanggal). */
    public function days(): ?int
    {
        return $this->isAll() ? null : (int) $this->from->diffInDays($this->to) + 1;
    }

    /** Kalimat pendek: "hari ini", "kemarin", "7 hari terakhir", atau tanggal. */
    public function phrase(): string
    {
        return match ($this->preset) {
            'semua' => 'semua tanggal',
            'hari_ini' => 'hari ini',
            'kemarin' => 'kemarin',
            '7_hari' => '7 hari terakhir',
            '30_hari' => '30 hari terakhir',
            default => $this->label(),
        };
    }

    /** @return array<string, string> */
    public function query(): array
    {
        return match (true) {
            $this->preset === 'semua' => [],
            $this->preset === 'rentang' => ['periode' => 'rentang', 'dari' => $this->from->toDateString(), 'sampai' => $this->to->toDateString()],
            default => ['periode' => $this->preset],
        };
    }

    public static function timezone(): string
    {
        return (string) config('orders.number_timezone');
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::timezone());

        return $date !== false && $date->toDateString() === $value ? $date : null;
    }
}
