<?php

namespace App\Modules\Inventory\Enums;

/**
 * Jenis mutasi stok (§14.4.3–§14.4.6). Tiap jenis mengubah saldo tersedia dan/atau saldo rusak
 * (OD-17). Pemakaian & pengembalian menyusul Slice 5B, retur supplier Slice 7.
 */
enum StockMovementType: string
{
    case StokAwal = 'stok_awal';
    case PenyesuaianMasuk = 'penyesuaian_masuk';
    case PenyesuaianKeluar = 'penyesuaian_keluar';
    case Pembelian = 'pembelian';
    case TandaiRusak = 'tandai_rusak';
    case BuangRusak = 'buang_rusak';

    public function label(): string
    {
        return match ($this) {
            self::StokAwal => 'Stok awal',
            self::PenyesuaianMasuk => 'Penyesuaian (+)',
            self::PenyesuaianKeluar => 'Penyesuaian (−)',
            self::Pembelian => 'Pembelian',
            self::TandaiRusak => 'Tandai rusak',
            self::BuangRusak => 'Buang barang rusak',
        };
    }

    /** Arah perubahan saldo tersedia per 1 pcs. */
    public function availableSign(): int
    {
        return match ($this) {
            self::StokAwal, self::PenyesuaianMasuk, self::Pembelian => 1,
            self::PenyesuaianKeluar, self::TandaiRusak => -1,
            self::BuangRusak => 0,
        };
    }

    /** Arah perubahan saldo rusak per 1 pcs (OD-17). */
    public function damagedSign(): int
    {
        return match ($this) {
            self::TandaiRusak => 1,
            self::BuangRusak => -1,
            default => 0,
        };
    }

    public function requiresReason(): bool
    {
        return ! in_array($this, [self::StokAwal, self::Pembelian], true);
    }

    /** Boleh dicatat dari form stok di halaman sparepart (pembelian lewat form Pembelian). */
    public function isManual(): bool
    {
        return $this !== self::Pembelian;
    }

    /** @return list<self> */
    public static function manualCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->isManual()));
    }
}
