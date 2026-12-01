<?php

namespace App\Modules\Orders\Models\Concerns;

use LogicException;

/**
 * Baris riwayat append-only (§9.1): hanya insert, tanpa update atau delete
 * lewat model. Tabelnya hanya punya created_at.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function () {
            throw new LogicException('Riwayat bersifat append-only dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Riwayat bersifat append-only dan tidak boleh dihapus.');
        });
    }

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
