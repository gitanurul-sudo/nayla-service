<?php

namespace App\Modules\Inventory\Enums;

/**
 * Jenis mutasi stok (§14.4.3–§14.4.6). Tiap jenis mengubah saldo tersedia dan/atau saldo rusak
 * (OD-17). Pemakaian & pengembalian (Slice 5B) lewat Repairs; retur supplier Slice 7.
 */
enum StockMovementType: string
{
    case StokAwal = 'stok_awal';
    case PenyesuaianMasuk = 'penyesuaian_masuk';
    case PenyesuaianKeluar = 'penyesuaian_keluar';
    case Pembelian = 'pembelian';
    case TandaiRusak = 'tandai_rusak';
    case BuangRusak = 'buang_rusak';
    case Pemakaian = 'pemakaian';
    case Pengembalian = 'pengembalian';
    case PengembalianRusak = 'pengembalian_rusak';

    public function label(): string
    {
        return match ($this) {
            self::StokAwal => 'Stok awal',
            self::PenyesuaianMasuk => 'Penyesuaian (+)',
            self::PenyesuaianKeluar => 'Penyesuaian (−)',
            self::Pembelian => 'Pembelian',
            self::TandaiRusak => 'Tandai rusak',
            self::BuangRusak => 'Buang barang rusak',
            self::Pemakaian => 'Pemakaian',
            self::Pengembalian => 'Pengembalian (ke stok)',
            self::PengembalianRusak => 'Pengembalian (rusak)',
        };
    }

    /** Arah perubahan saldo tersedia per 1 pcs. */
    public function availableSign(): int
    {
        return match ($this) {
            self::StokAwal, self::PenyesuaianMasuk, self::Pembelian, self::Pengembalian => 1,
            self::PenyesuaianKeluar, self::TandaiRusak, self::Pemakaian => -1,
            self::BuangRusak, self::PengembalianRusak => 0,
        };
    }

    /** Arah perubahan saldo rusak per 1 pcs (OD-17). */
    public function damagedSign(): int
    {
        return match ($this) {
            self::TandaiRusak, self::PengembalianRusak => 1,
            self::BuangRusak => -1,
            default => 0,
        };
    }

    public function requiresReason(): bool
    {
        return ! in_array($this, [self::StokAwal, self::Pembelian, self::Pemakaian], true);
    }

    /** Boleh dicatat dari form stok di halaman sparepart (pembelian/pemakaian/pengembalian lewat alurnya). */
    public function isManual(): bool
    {
        return ! in_array($this, [self::Pembelian, self::Pemakaian, self::Pengembalian, self::PengembalianRusak], true);
    }

    /** @return list<self> */
    public static function manualCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->isManual()));
    }
}
