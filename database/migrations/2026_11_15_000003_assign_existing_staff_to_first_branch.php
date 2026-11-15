<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration C — hubungkan akun staf yang sudah ada ke cabang NS01
 * (ADR-001 §7.2, OD-35). Hanya kolom users.branch_id yang diubah.
 *
 * Prinsip: validasi seluruh kondisi lebih dulu, baru menulis, dalam satu
 * transaksi dengan baris users dikunci (SELECT … FOR UPDATE).
 *
 * Per role, dihitung TOTAL akun (termasuk yang sudah memiliki branch_id):
 *   0                        → lewati
 *   tepat 1, branch_id NULL  → isi NS01
 *   tepat 1, branch_id NS01  → tidak diubah
 *   tepat 1, cabang lain     → gagal
 *   lebih dari 1             → gagal
 * Akun dengan role selain admin/teknisi → gagal.
 *
 * Ini pengaman sekali jalan, bukan pembatasan jumlah akun.
 * Daftar role dan identitas cabang sengaja ditulis di sini (snapshot), bukan dari
 * App\Modules\Users\Enums\Role, agar migration tidak berubah perilaku bila role
 * baru (mis. Owner) ditambahkan kelak.
 */
return new class extends Migration
{
    private const BRANCH_CODE = 'NS01';

    /** "Nayla Service – Cabang ITC" dengan tanda pisah en dash (U+2013). */
    private const BRANCH_NAME = "Nayla Service \u{2013} Cabang ITC";

    private const ROLES = ['admin', 'teknisi'];

    /** Atribut yang wajib identik sebelum dan sesudah migration. */
    private const PRESERVED = ['email', 'password', 'role', 'is_active', 'updated_at'];

    public function up(): void
    {
        DB::transaction(function () {
            $branchId = $this->resolveFirstBranchId();

            $users = DB::table('users')
                ->select(['id', 'branch_id', ...self::PRESERVED])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $toAssign = $this->validateAndPlan($users, $branchId);

            foreach ($toAssign as $userId) {
                // Query builder (bukan Eloquent) sehingga updated_at tidak tersentuh.
                $affected = DB::table('users')
                    ->where('id', $userId)
                    ->whereNull('branch_id')
                    ->update(['branch_id' => $branchId]);

                if ($affected !== 1) {
                    $this->fail('update akun tidak mengenai tepat satu baris');
                }
            }

            $this->assertPreservedAttributes($users);
        });
    }

    /**
     * Tidak mengubah data (kolom branch_id dihapus oleh down() Migration B), tetapi
     * menjalankan guard rollback lebih dulu.
     */
    public function down(): void
    {
        // C adalah migration PERTAMA yang di-rollback (C → B → A). Guard ini menolak
        // rollback fondasi yang tidak aman sebelum B sempat menghapus users.branch_id.
        $this->assertSafeToRollBack();
    }

    /**
     * Guard rollback fondasi cabang — logika identik di Migration A, B, dan C,
     * dijalankan sebelum perubahan apa pun.
     *
     * Rollback hanya boleh bila tabel branches tidak ada/kosong, atau hanya berisi
     * NS01 dengan identitas asli (kode, nama persis, aktif). Cabang tambahan atau
     * NS01 yang identitasnya berubah → rollback ditolak tanpa mengubah database.
     */
    private function assertSafeToRollBack(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $branches = DB::table('branches')->orderBy('id')->get(['code', 'name', 'is_active']);

        if ($branches->count() > 1) {
            $this->refuseRollback(sprintf(
                'tabel branches berisi %d cabang (%s); hanya cabang awal %s yang boleh ada',
                $branches->count(),
                $branches->pluck('code')->implode(', '),
                self::BRANCH_CODE,
            ));
        }

        $only = $branches->first();

        if ($only !== null && ($only->code !== self::BRANCH_CODE || $only->name !== self::BRANCH_NAME || (int) $only->is_active !== 1)) {
            $this->refuseRollback(sprintf(
                'identitas cabang %s tidak lagi sesuai ADR-001 (kode/nama persis dan aktif)',
                self::BRANCH_CODE,
            ));
        }
    }

    private function refuseRollback(string $reason): never
    {
        throw new RuntimeException(
            'Rollback assign_existing_staff_to_first_branch dibatalkan: '.$reason.'. '
            .'Tidak ada tabel, kolom, atau data yang diubah.'
        );
    }

    private function resolveFirstBranchId(): int
    {
        $branch = DB::table('branches')
            ->where('code', self::BRANCH_CODE)
            ->lockForUpdate()
            ->first();

        if ($branch === null) {
            $this->fail(sprintf('cabang %s tidak ditemukan', self::BRANCH_CODE));
        }

        if ($branch->code !== self::BRANCH_CODE || $branch->name !== self::BRANCH_NAME) {
            $this->fail(sprintf('identitas cabang %s tidak sesuai (kode/nama harus persis)', self::BRANCH_CODE));
        }

        if ((int) $branch->is_active !== 1) {
            $this->fail(sprintf('cabang %s nonaktif', self::BRANCH_CODE));
        }

        return (int) $branch->id;
    }

    /**
     * Memeriksa seluruh akun dan mengembalikan id akun yang perlu diisi.
     * Bila ada satu saja kondisi gagal, tidak ada yang ditulis.
     *
     * @param  Collection<int, object>  $users
     * @return list<int>
     */
    private function validateAndPlan(Collection $users, int $branchId): array
    {
        $problems = [];

        $unknownRoles = $users->reject(fn (object $user) => in_array($user->role, self::ROLES, true));

        if ($unknownRoles->isNotEmpty()) {
            $problems[] = sprintf(
                '%d akun memiliki role selain admin/teknisi (%s)',
                $unknownRoles->count(),
                $unknownRoles->pluck('role')->unique()->sort()->implode(', '),
            );
        }

        $toAssign = [];

        foreach (self::ROLES as $role) {
            $accounts = $users->where('role', $role)->values();
            $total = $accounts->count();

            if ($total === 0) {
                continue;
            }

            if ($total > 1) {
                $problems[] = sprintf(
                    'role %s memiliki %d akun (%s); hanya tepat satu akun per role yang dapat dihubungkan otomatis',
                    $role,
                    $total,
                    $this->describeBranches($accounts, $branchId),
                );

                continue;
            }

            $account = $accounts->first();

            if ($account->branch_id === null) {
                $toAssign[] = (int) $account->id;
            } elseif ((int) $account->branch_id !== $branchId) {
                $problems[] = sprintf(
                    'role %s: satu akun sudah terhubung ke cabang lain (%s)',
                    $role,
                    $this->describeBranches($accounts, $branchId),
                );
            }
        }

        if ($problems !== []) {
            $this->fail(implode('; ', $problems));
        }

        return $toAssign;
    }

    /**
     * Ringkasan jumlah akun per kategori branch_id, tanpa email atau hash password.
     *
     * @param  Collection<int, object>  $accounts
     */
    private function describeBranches(Collection $accounts, int $branchId): string
    {
        $empty = $accounts->whereNull('branch_id')->count();
        $first = $accounts->filter(fn (object $user) => $user->branch_id !== null && (int) $user->branch_id === $branchId)->count();
        $other = $accounts->count() - $empty - $first;

        return sprintf('branch_id kosong: %d, %s: %d, cabang lain: %d', $empty, self::BRANCH_CODE, $first, $other);
    }

    /**
     * @param  Collection<int, object>  $before
     */
    private function assertPreservedAttributes(Collection $before): void
    {
        $after = DB::table('users')
            ->select(['id', ...self::PRESERVED])
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        foreach ($before as $user) {
            $current = $after->get($user->id);

            foreach (self::PRESERVED as $column) {
                if ($current === null || $current->{$column} !== $user->{$column}) {
                    $this->fail(sprintf('atribut %s salah satu akun berubah selama migration', $column));
                }
            }
        }

        if ($after->count() !== $before->count()) {
            $this->fail('jumlah akun berubah selama migration');
        }
    }

    private function fail(string $reason): never
    {
        throw new RuntimeException(
            'Migration assign_existing_staff_to_first_branch dibatalkan; tidak ada data akun yang diubah. '
            .'Penyebab: '.$reason.'.'
        );
    }
};
