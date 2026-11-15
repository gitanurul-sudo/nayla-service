<?php

namespace App\Support\Branches\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Konteks cabang staf tidak dapat ditentukan (ADR-001 §7.3 A): gagal tertutup.
 *
 * Alasan teknis disimpan di $reason untuk pencatatan; pesan HTTP tetap umum
 * agar tidak membocorkan detail internal.
 */
final class StaffBranchUnavailable extends HttpException
{
    public const NOT_AUTHENTICATED = 'not_authenticated';

    public const NOT_STAFF_ACCOUNT = 'not_staff_account';

    public const MISSING_BRANCH = 'missing_branch';

    public const BRANCH_NOT_FOUND = 'branch_not_found';

    public const BRANCH_INACTIVE = 'branch_inactive';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(403, 'Akses ditolak.');
    }
}
