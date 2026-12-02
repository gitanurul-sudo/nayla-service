<?php

namespace App\Modules\Purchases\Enums;

use App\Modules\Inventory\Enums\StockMovementType;

/** Asal barang retur supplier (keputusan 7-1b): stok rusak atau stok tersedia (salah kirim/tipe). */
enum ReturnSource: string
{
    case Rusak = 'rusak';
    case Tersedia = 'tersedia';

    public function label(): string
    {
        return match ($this) {
            self::Rusak => 'Stok rusak',
            self::Tersedia => 'Stok tersedia',
        };
    }

    /** Mutasi saat barang dikirim ke supplier (keluar dari saldo asal). */
    public function sendMovement(): StockMovementType
    {
        return match ($this) {
            self::Rusak => StockMovementType::ReturSupplierRusak,
            self::Tersedia => StockMovementType::ReturSupplier,
        };
    }

    /** Mutasi bila supplier menolak: barang kembali ke saldo asal. */
    public function rejectMovement(): StockMovementType
    {
        return match ($this) {
            self::Rusak => StockMovementType::ReturDitolakRusak,
            self::Tersedia => StockMovementType::ReturDitolak,
        };
    }
}
