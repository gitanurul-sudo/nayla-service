<?php

namespace App\Support\Branches;

use App\Support\Branches\Exceptions\SystemBranchUnavailable;
use Illuminate\Contracts\Foundation\Application;

/**
 * Konteks cabang untuk proses sistem tanpa sesi staf — perintah CLI, queue job,
 * proses terjadwal (ADR-001 §7.3 C, §7.4).
 *
 * - Hanya berlaku di dalam run(); setelah selesai (termasuk saat exception)
 *   konteks sebelumnya dipulihkan.
 * - Cabang selalu dibaca ulang dari database berdasarkan id dan wajib aktif,
 *   baik saat masuk maupun setiap kali dipakai. Objek Branch yang dibentuk di
 *   memori (mis. dari input) tidak dipercaya.
 * - Hanya untuk proses console (CLI, queue worker, scheduler). Saat aplikasi
 *   melayani request HTTP, run() DITOLAK saat runtime — termasuk bila dipanggil
 *   tidak langsung dari service — sehingga cabang sistem tidak pernah dapat
 *   dipilih lewat request. BranchIsolationArchitectureTest juga melarangnya di
 *   Controllers/Requests/Middleware/routes/views.
 * - Cabangnya wajib berasal dari resolver sistem (mis. ProvisioningBranchResolver).
 *
 * Didaftarkan sebagai scoped binding agar status tidak bocor antar request/job.
 */
final class SystemBranchContext
{
    private ?int $branchId = null;

    public function __construct(private readonly Application $app) {}

    /**
     * @template TResult
     *
     * @param  callable(Branch): TResult  $callback
     * @return TResult
     *
     * @throws SystemBranchUnavailable
     */
    public function run(Branch $branch, callable $callback): mixed
    {
        if (! $this->app->runningInConsole()) {
            throw new SystemBranchUnavailable('Konteks cabang sistem hanya untuk proses console (CLI/queue/scheduler).');
        }

        $trusted = $this->load($branch->getKey());
        $previous = $this->branchId;
        $this->branchId = $trusted->id;

        try {
            return $callback($trusted);
        } finally {
            $this->branchId = $previous;
        }
    }

    public function isActive(): bool
    {
        return $this->branchId !== null;
    }

    /**
     * Id cabang sistem yang sedang berlaku; diverifikasi ulang masih aktif.
     *
     * @throws SystemBranchUnavailable
     */
    public function id(): int
    {
        if ($this->branchId === null) {
            throw new SystemBranchUnavailable('Tidak ada konteks cabang sistem yang aktif.');
        }

        return $this->load($this->branchId)->id;
    }

    private function load(mixed $id): Branch
    {
        $branch = $id === null ? null : Branch::query()->find($id);

        if ($branch === null) {
            throw new SystemBranchUnavailable('Cabang untuk konteks sistem tidak ditemukan.');
        }

        if (! $branch->is_active) {
            throw new SystemBranchUnavailable("Cabang {$branch->code} nonaktif; proses sistem dihentikan.");
        }

        return $branch;
    }
}
