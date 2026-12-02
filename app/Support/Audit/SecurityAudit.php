<?php

namespace App\Support\Audit;

use BackedEnum;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pencatat audit keamanan (TS-3, §16.12). Tidak pernah menerima nilai rahasia:
 * hanya nama aksi dan identitas objek. Akun Teknisi bersama dicatat sebagai
 * akun, bukan individu (D8).
 */
class SecurityAudit
{
    public function record(string $action, string $subjectType, int $subjectId, ?int $branchId, ?Authenticatable $actor): AuditLog
    {
        $role = $actor instanceof Model ? $actor->getAttribute('role') : null;

        $log = new AuditLog;
        $log->forceFill([
            'branch_id' => $branchId,
            'user_id' => $actor?->getAuthIdentifier(),
            'user_role' => $role instanceof BackedEnum ? $role->value : $role,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
        ])->save();

        return $log;
    }
}
