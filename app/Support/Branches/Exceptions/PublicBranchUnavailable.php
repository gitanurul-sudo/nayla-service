<?php

namespace App\Support\Branches\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Konteks cabang publik tidak dapat ditentukan karena jumlah cabang aktif
 * bukan tepat satu (ADR-001 §7.3 B): gagal tertutup, request tidak diproses.
 */
final class PublicBranchUnavailable extends HttpException
{
    public function __construct(public readonly int $activeBranches)
    {
        parent::__construct(503, 'Layanan sedang tidak tersedia.');
    }
}
