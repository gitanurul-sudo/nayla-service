<?php

namespace App\Support\Branches\Contracts;

/**
 * Akun staf yang terikat ke satu cabang melalui users.branch_id.
 *
 * Kontrak ini ada di app/Support agar StaffBranchContext tidak bergantung pada
 * modul Users (app/Support tidak boleh bergantung pada modul mana pun).
 */
interface HasStaffBranch
{
    /**
     * Nilai users.branch_id akun ini, atau null bila belum terhubung ke cabang.
     */
    public function staffBranchId(): ?int;
}
