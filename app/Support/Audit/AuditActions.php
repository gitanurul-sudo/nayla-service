<?php

namespace App\Support\Audit;

/**
 * Label aksi audit untuk halaman baca audit log Admin (follow-up). Nama aksi = string yang
 * ditulis modul pemilik lewat SecurityAudit; di sini hanya terjemahan tampilan + grup filter.
 */
final class AuditActions
{
    /** @var array<string, string> */
    private const LABELS = [
        'device_access.viewed' => 'Melihat PIN/pola perangkat',
        'device_access.cleared' => 'Nilai akses perangkat dihapus',
        'diagnosis.started' => 'Diagnosis dimulai',
        'diagnosis.submitted' => 'Diagnosis dikirim ke Admin',
        'diagnosis.corrected' => 'Diagnosis dikoreksi Admin',
        'diagnosis.approved' => 'Diagnosis disetujui',
        'diagnosis.revision_requested' => 'Diagnosis diminta revisi / dibuka lagi',
        'quote.sent' => 'Penawaran dikirim',
        'quote.accepted' => 'Pelanggan menyetujui penawaran',
        'quote.rejected' => 'Pelanggan menolak penawaran',
    ];

    /** @var array<string, string> */
    public const GROUPS = [
        'device_access' => 'Akses perangkat',
        'diagnosis' => 'Diagnosis',
        'quote' => 'Penawaran',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    public static function isGroup(?string $group): bool
    {
        return $group !== null && array_key_exists($group, self::GROUPS);
    }
}
