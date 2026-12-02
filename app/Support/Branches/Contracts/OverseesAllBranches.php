<?php

namespace App\Support\Branches\Contracts;

/**
 * Akun yang boleh MELIHAT data semua cabang (role Owner, Slice 10). Kontrak di app/Support agar
 * OwnerBranchContext tidak bergantung pada modul Users.
 */
interface OverseesAllBranches
{
    public function overseesAllBranches(): bool;
}
