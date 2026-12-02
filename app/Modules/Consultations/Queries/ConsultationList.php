<?php

namespace App\Modules\Consultations\Queries;

use App\Modules\Consultations\Enums\ConsultationStatus;
use App\Modules\Consultations\Models\Consultation;
use App\Support\WhatsApp\WhatsAppNumber;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Daftar konsultasi Admin, HANYA cabang login (global scope; §16.8).
 * Tanpa cache: status berubah tiap klik "Hubungi", kartu harus selalu terkini.
 */
final class ConsultationList
{
    public const PER_PAGE = 20;

    /**
     * @return LengthAwarePaginator<int, Consultation>
     */
    public function paginate(string $keyword, ?ConsultationStatus $status, ?string $date): LengthAwarePaginator
    {
        return Consultation::query()
            ->when($keyword !== '', fn (Builder $query) => $this->search($query, $keyword))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($date, fn (Builder $query) => $this->onLocalDate($query, $date))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE, ['id', 'code', 'name', 'whatsapp', 'device_model', 'complaint', 'status', 'created_at'])
            ->withQueryString();
    }

    /**
     * Kartu §16.8: masuk / belum / sudah dihubungi (2 COUNT ber-index).
     *
     * @return array{total: int, pending: int, done: int}
     */
    public function counts(): array
    {
        $total = Consultation::query()->count();
        $pending = Consultation::query()->where('status', ConsultationStatus::BelumDihubungi)->count();

        return ['total' => $total, 'pending' => $pending, 'done' => $total - $pending];
    }

    /**
     * @param  Builder<Consultation>  $query
     */
    private function search(Builder $query, string $keyword): void
    {
        $digits = WhatsAppNumber::searchDigits($keyword);
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        $query->where(function (Builder $query) use ($like, $digits) {
            $query->where('code', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('device_model', 'like', $like);

            if ($digits !== '') {
                $query->orWhere('whatsapp', 'like', '%'.$digits.'%');
            }
        });
    }

    /**
     * Tanggal lokal (WIB) → rentang UTC agar index created_at tetap terpakai.
     *
     * @param  Builder<Consultation>  $query
     */
    private function onLocalDate(Builder $query, string $date): void
    {
        $start = Carbon::createFromFormat('Y-m-d', $date, config('consultations.timezone'))->startOfDay();

        $query->whereBetween('created_at', [$start->copy()->utc(), $start->copy()->endOfDay()->utc()]);
    }
}
