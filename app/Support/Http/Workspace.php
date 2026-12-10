<?php

namespace App\Support\Http;

use App\Support\Branches\Branch;

/**
 * Area kerja halaman sparepart/stok (Slice 13A). Halaman yang sama dipakai dua jalur:
 * - Admin: /admin/... (cabang = akun staf);
 * - Owner per toko: /owner/toko/{kode}/... (cabang dipilih Owner, diset OwnerActsForBranch).
 *
 * View dan controller memanggil route()/layout() di sini agar link, redirect dan layout ikut jalur
 * yang sedang dibuka. Toko Owner disimpan di atribut REQUEST (bukan di objek ini) agar tidak pernah
 * terbawa ke request lain (test, queue worker, Octane).
 */
final class Workspace
{
    private const ATTRIBUTE = 'workspace.owner_branch';

    public function actAsOwner(Branch $branch): void
    {
        request()->attributes->set(self::ATTRIBUTE, $branch);
    }

    public function isOwner(): bool
    {
        return $this->branch() !== null;
    }

    public function branch(): ?Branch
    {
        $branch = request()->attributes->get(self::ATTRIBUTE);

        return $branch instanceof Branch ? $branch : null;
    }

    /**
     * Kolom "harga toko" sparepart (CR-UJI-9): Owner selalu melihat; Admin hanya bila tokonya
     * menjual sparepart lepas (branches.sells_parts, saat ini ITC).
     */
    public function showsShopPrice(): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $branchId = request()->user()?->getAttribute('branch_id');

        return $branchId !== null && (bool) Branch::query()->whereKey($branchId)->value('sells_parts');
    }

    /**
     * URL untuk nama route TANPA awalan area (mis. 'sparepart.show').
     */
    public function route(string $name, mixed $parameters = []): string
    {
        $parameters = is_array($parameters) ? $parameters : [$parameters];
        $branch = $this->branch();

        if ($branch === null) {
            return route('admin.'.$name, $parameters);
        }

        // Detail pesanan dari Owner = nota baca saja (Slice 12B).
        if ($name === 'pesanan.show') {
            $order = $parameters[0] ?? $parameters['order'] ?? null;

            return route('owner.layanan.nota', ['branch' => $branch->code, 'order' => is_object($order) ? $order->getKey() : $order]);
        }

        return route('owner.toko.'.$name, ['branch' => $branch->code] + $parameters);
    }

    /** Apakah request sekarang berada di salah satu route (tanpa awalan area). */
    public function routeIs(string ...$patterns): bool
    {
        $prefix = $this->isOwner() ? 'owner.toko.' : 'admin.';

        return request()->routeIs(...array_map(fn (string $p) => $prefix.$p, $patterns));
    }

    public function layout(): string
    {
        return $this->isOwner() ? 'owner.toko-layout' : 'admin.pesanan.layout';
    }
}
