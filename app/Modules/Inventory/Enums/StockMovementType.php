<?php

namespace App\Modules\Inventory\Enums;

/**
 * Jenis mutasi stok (§14.4.3–§14.4.6). Inventori Dasar memakai stok awal dan
 * penyesuaian; masuk pembelian, pemakaian, pengembalian, rusak, retur menyusul Slice 5/7.
 */
enum StockMovementType: string
{
    case StokAwal = 'stok_awal';
    case PenyesuaianMasuk = 'penyesuaian_masuk';
    case PenyesuaianKeluar = 'penyesuaian_keluar';

    public function label(): string
    {
        return match ($this) {
            self::StokAwal => 'Stok awal',
            self::PenyesuaianMasuk => 'Penyesuaian (+)',
            self::PenyesuaianKeluar => 'Penyesuaian (−)',
        };
    }

    public function sign(): int
    {
        return $this === self::PenyesuaianKeluar ? -1 : 1;
    }

    public function requiresReason(): bool
    {
        return $this !== self::StokAwal;
    }
}
