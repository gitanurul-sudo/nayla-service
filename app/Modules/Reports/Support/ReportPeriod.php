<?php

namespace App\Modules\Reports\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Periode laporan/dashboard (FR-ADM-DSH-01). Dihitung pada hari kalender Asia/Jakarta,
 * dipakai sebagai rentang UTC setengah-terbuka [start, end).
 */
final class ReportPeriod
{
    public const PRESETS = [
        'hari_ini' => 'Hari Ini',
        'kemarin' => 'Kemarin',
        '7_hari' => '7 Hari',
        '30_hari' => '30 Hari',
        'tahun_ini' => 'Tahun Ini',
        'rentang' => 'Rentang',
    ];

    /** Batas rentang manual: cukup untuk banding tahunan, mencegah query tak terbatas. */
    public const MAX_RANGE_DAYS = 731;

    private function __construct(
        public readonly string $preset,
        /** Hari pertama (lokal, 00:00). */
        public readonly CarbonImmutable $from,
        /** Hari terakhir (lokal, inklusif). */
        public readonly CarbonImmutable $to,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $preset = (string) $request->query('periode', 'hari_ini');

        if ($preset === 'rentang') {
            $from = self::date($request->query('dari'));
            $to = self::date($request->query('sampai'));

            if ($from !== null && $to !== null && $from->lte($to) && $from->diffInDays($to) < self::MAX_RANGE_DAYS) {
                return new self('rentang', $from, $to);
            }
        }

        return self::preset(array_key_exists($preset, self::PRESETS) && $preset !== 'rentang' ? $preset : 'hari_ini');
    }

    public static function preset(string $preset, ?CarbonImmutable $now = null): self
    {
        $today = ($now ?? CarbonImmutable::now(self::timezone()))->setTimezone(self::timezone())->startOfDay();

        return match ($preset) {
            'kemarin' => new self($preset, $today->subDay(), $today->subDay()),
            '7_hari' => new self($preset, $today->subDays(6), $today),
            '30_hari' => new self($preset, $today->subDays(29), $today),
            'tahun_ini' => new self($preset, $today->startOfYear(), $today),
            default => new self('hari_ini', $today, $today),
        };
    }

    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self('rentang', $from->setTimezone(self::timezone())->startOfDay(), $to->setTimezone(self::timezone())->startOfDay());
    }

    /** Periode pembanding: panjang sama, tepat sebelum periode ini (FR-ADM-REP-05). */
    public function previous(): self
    {
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return new self('rentang', $this->from->subDays($days), $this->from->subDay());
    }

    public static function year(int $year): self
    {
        $first = CarbonImmutable::create($year, 1, 1, 0, 0, 0, self::timezone());

        return new self('rentang', $first, $first->endOfYear()->startOfDay());
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function start(): CarbonImmutable
    {
        return $this->from->utc();
    }

    public function end(): CarbonImmutable
    {
        return $this->to->addDay()->utc();
    }

    /** Batas snapshot status: akhir periode, atau sekarang bila periode masih berjalan. */
    public function snapshotAt(): CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');

        return $this->end()->lt($now) ? $this->end() : $now;
    }

    public function label(): string
    {
        $fmt = fn (CarbonImmutable $d) => $d->locale('id')->translatedFormat('j M Y');

        return $this->from->eq($this->to) ? $fmt($this->from) : $fmt($this->from).' – '.$fmt($this->to);
    }

    /** @return array<string, string> */
    public function query(): array
    {
        return $this->preset === 'rentang'
            ? ['periode' => 'rentang', 'dari' => $this->from->toDateString(), 'sampai' => $this->to->toDateString()]
            : ['periode' => $this->preset];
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
