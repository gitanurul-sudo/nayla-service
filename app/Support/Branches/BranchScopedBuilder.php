<?php

namespace App\Support\Branches;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Builder Eloquent untuk model ber-cabang (dipasang oleh trait BelongsToBranch).
 *
 * Operasi massal tidak menjalankan event model, dan method yang tidak dikenal
 * Eloquent diteruskan ke query mentah SEBELUM global scope diterapkan. Builder
 * ini menutup kedua jalur tersebut:
 *
 * - insert()/insertGetId(): setiap baris divalidasi TrustedBranchResolver
 *   (branch_id kosong diisi dari konteks; nilai lain ditolak). save()/create()
 *   juga melewati jalur ini.
 * - update()/increment()/decrement() yang menyentuh branch_id → ditolak.
 *   Kolom lain tetap boleh dan tetap dibatasi scope cabang.
 * - update/increment/decrement/touch/delete/forceDelete selalu dibatasi ke cabang
 *   tulis dari TrustedBranchResolver, termasuk saat dipanggil Laravel untuk
 *   instance model (newModelQuery tanpa global scope).
 * - forceDelete() → dijalankan DENGAN scope cabang (bawaan Laravel tanpa scope).
 * - insertOrIgnore/insertUsing/insertOrIgnoreUsing/upsert/updateOrInsert/
 *   updateFrom/incrementEach/decrementEach/truncate dan setiap method tulis lain
 *   yang diteruskan ke query mentah → ditolak.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class BranchScopedBuilder extends Builder
{
    /**
     * Prefiks method tulis yang tidak boleh diteruskan ke query mentah.
     */
    private const RAW_WRITE_PREFIXES = ['insert', 'update', 'upsert', 'delete', 'truncate', 'increment', 'decrement', 'forcedelete'];

    public function update(array $values)
    {
        $this->rejectBranchColumn($values);
        $this->constrainToWritableBranch();

        return parent::update($values);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->rejectBranchColumn([$column => null] + $extra);
        $this->constrainToWritableBranch();

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->rejectBranchColumn([$column => null] + $extra);
        $this->constrainToWritableBranch();

        return parent::decrement($column, $amount, $extra);
    }

    public function touch($column = null)
    {
        $this->constrainToWritableBranch();

        return parent::touch($column);
    }

    public function delete()
    {
        $this->constrainToWritableBranch();

        return parent::delete();
    }

    /**
     * Bawaan Laravel menjalankan $this->query->delete() tanpa scope apa pun;
     * di sini dijalankan dengan scope cabang dan pembatasan cabang tulis.
     */
    public function forceDelete()
    {
        $this->constrainToWritableBranch();

        return $this->toBase()->delete();
    }

    public function insert(array $values)
    {
        if ($values === []) {
            return true;
        }

        $isSingleRow = ! is_array(reset($values));
        $rows = array_map(fn (array $row) => $this->authorizeRow($row), $isSingleRow ? [$values] : $values);

        return $this->getQuery()->insert($isSingleRow ? $rows[0] : $rows);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        return $this->getQuery()->insertGetId($this->authorizeRow($values), $sequence);
    }

    public function insertOrIgnore(array $values): never
    {
        $this->rejectMassWrite('insertOrIgnore');
    }

    public function insertUsing(array $columns, $query): never
    {
        $this->rejectMassWrite('insertUsing');
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->rejectMassWrite('upsert');
    }

    /**
     * Menutup method tulis yang diteruskan ke query mentah tanpa scope
     * (passthru Eloquent maupun forwardCallTo), mis. insertOrIgnoreUsing,
     * updateOrInsert, updateFrom, incrementEach, decrementEach, truncate.
     */
    public function __call($method, $parameters)
    {
        // Local scope dan macro adalah kode model/aplikasi yang tetap melewati
        // builder ini (dan scope cabang), bukan query mentah: jangan diblokir.
        if ($this->hasNamedScope($method) || $this->hasMacro($method) || static::hasGlobalMacro($method)) {
            return parent::__call($method, $parameters);
        }

        $lower = strtolower((string) $method);

        foreach (self::RAW_WRITE_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                $this->rejectMassWrite($method);
            }
        }

        return parent::__call($method, $parameters);
    }

    /**
     * Membatasi update/delete ke cabang tulis dari TrustedBranchResolver.
     *
     * Wajib karena Laravel menyimpan dan menghapus instance model lewat
     * newModelQuery() yang TIDAK memuat global scope (hanya WHERE id = ?):
     * tanpa ini, instance cabang lain yang sudah dimuat dapat diubah/dihapus.
     * Pada query yang sudah ber-scope, syarat ini redundan dan tidak mengubah hasil.
     */
    private function constrainToWritableBranch(): void
    {
        $this->where($this->model->qualifyColumn('branch_id'), app(TrustedBranchResolver::class)->forWrite());
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function authorizeRow(array $row): array
    {
        $row['branch_id'] = app(TrustedBranchResolver::class)->authorizeWrite($row['branch_id'] ?? null);

        return $row;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function rejectBranchColumn(array $values): void
    {
        foreach (array_keys($values) as $column) {
            if ($column === 'branch_id' || str_ends_with((string) $column, '.branch_id')) {
                throw new LogicException('Cabang data bisnis tidak boleh dipindahkan.');
            }
        }
    }

    private function rejectMassWrite(string $method): never
    {
        throw new LogicException(
            "{$method}() tidak diizinkan pada model ber-cabang karena dapat melewati isolasi cabang; gunakan create()/save() atau update() ber-scope."
        );
    }
}
