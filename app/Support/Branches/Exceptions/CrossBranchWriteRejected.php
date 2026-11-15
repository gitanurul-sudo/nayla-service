<?php

namespace App\Support\Branches\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Penulisan data dengan branch_id yang tidak sama dengan cabang dari konteks
 * tepercaya (staf, sistem, atau publik) — ADR-001 §4.2, §7.4. Pesan HTTP umum.
 */
final class CrossBranchWriteRejected extends HttpException
{
    public function __construct()
    {
        parent::__construct(403, 'Akses ditolak.');
    }
}
