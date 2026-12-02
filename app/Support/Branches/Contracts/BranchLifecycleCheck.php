<?php

namespace App\Support\Branches\Contracts;

use App\Support\Branches\Branch;

/**
 * Syarat aktivasi / nonaktif cabang dari modul (Slice 9B, keputusan 4a). Fondasi cabang (app/Support)
 * tidak mengenal modul; tiap modul mendaftarkan implementasi dengan tag TAG di service provider-nya.
 * Kembalikan daftar alasan penolakan (kosong = boleh).
 */
interface BranchLifecycleCheck
{
    public const TAG = 'nayla.branch-lifecycle-checks';

    /** @return list<string> */
    public function blockActivation(Branch $branch): array;

    /** @return list<string> */
    public function blockDeactivation(Branch $branch): array;
}
