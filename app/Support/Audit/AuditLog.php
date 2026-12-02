<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Catatan audit keamanan (TS-3). Append-only. Ditulis hanya lewat SecurityAudit.
 * branch_id nullable → tidak memakai BelongsToBranch; pembaca wajib memfilter
 * branch_id secara eksplisit.
 *
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property string|null $user_role
 * @property string $action
 * @property string $subject_type
 * @property int $subject_id
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log append-only.'));
        static::deleting(fn () => throw new LogicException('Audit log append-only.'));
    }
}
