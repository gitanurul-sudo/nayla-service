<?php

namespace App\Modules\Diagnosis\Queries;

use App\Modules\Diagnosis\Models\Diagnosis;
use App\Modules\Inventory\Models\SparePart;
use App\Modules\Inventory\Queries\CrossBranchStock;
use App\Modules\Orders\Enums\PhotoStage;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Collection;

/**
 * Data halaman diagnosis (Teknisi & Admin memakai form yang sama, keputusan 2a).
 *
 * Pilihan sparepart (keputusan 1c/5a): katalog aktif + stok cabang login; stok 0 tetap bisa
 * dipilih (label "Habis"). Admin juga melihat stok cabang lain (CrossBranchStock, baca saja).
 * Tidak di-cache: stok berubah terus.
 */
class DiagnosisPage
{
    public function __construct(private readonly CrossBranchStock $crossBranch) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Order $order, ?Diagnosis $diagnosis, bool $forAdmin): array
    {
        $current = null;
        $versions = collect();

        if ($diagnosis !== null) {
            $current = $diagnosis->draft()->with('partNeeds.sparePart:id,name')->first()
                ?? $diagnosis->latestVersion()->with('partNeeds.sparePart:id,name')->first();
            $versions = $diagnosis->versions()
                ->where('is_draft', false)
                ->with(['editor:id,name', 'partNeeds.sparePart:id,name'])
                ->orderByDesc('version_number')
                ->get();
        }

        $selectedIds = $current?->partNeeds->pluck('spare_part_id')->filter()->map(fn ($id) => (int) $id)->values()->all() ?? [];
        $parts = $this->partOptions($selectedIds);

        return [
            'order' => $order,
            'diagnosis' => $diagnosis,
            'current' => $current,
            'versions' => $versions,
            'partOptions' => $parts,
            'compatiblePartIds' => $this->compatibleWith($order, $parts),
            'otherBranchStock' => $forAdmin ? $this->crossBranch->forParts($parts->modelKeys()) : collect(),
            'photos' => $order->photos()->where('stage', PhotoStage::Diagnosis)->orderBy('id')->get(['id', 'order_id', 'created_at']),
        ];
    }

    /**
     * @param  list<int>  $alwaysInclude
     * @return Collection<int, SparePart>
     */
    private function partOptions(array $alwaysInclude): Collection
    {
        return SparePart::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $alwaysInclude))
            ->with(['branchBalance:id,spare_part_id,available', 'deviceModels:id,brand,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'is_active', 'install_price', 'install_price_min']);
    }

    /**
     * Sparepart yang tipe HP-nya sama dengan HP pesanan (merek + tipe, huruf besar/kecil bebas) —
     * ditaruh paling atas di pilihan diagnosis.
     *
     * @param  Collection<int, SparePart>  $parts
     * @return list<int>
     */
    private function compatibleWith(Order $order, Collection $parts): array
    {
        $model = mb_strtolower(trim((string) $order->device_model));
        $brand = mb_strtolower(trim((string) $order->device_brand));
        if ($model === '') {
            return [];
        }

        return array_values($parts->filter(fn (SparePart $part) => $part->deviceModels->contains(
            fn ($device) => mb_strtolower($device->name) === $model
                && ($brand === '' || mb_strtolower($device->brand) === $brand),
        ))->modelKeys());
    }
}
