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
        'diagnosis.walk_in_decided' => 'Keputusan pelanggan dicatat langsung di toko',
        'quote.sent' => 'Penawaran dikirim',
        'quote.accepted' => 'Pelanggan menyetujui penawaran',
        'quote.rejected' => 'Pelanggan menolak penawaran',
        'payment.recorded' => 'Pembayaran dicatat',
        'payment.refunded' => 'Refund dicatat',
        'handover.recorded' => 'Serah terima HP dicatat',
        'supplier_return.sent' => 'Retur dikirim ke supplier',
        'supplier_return.resolved' => 'Hasil retur supplier dicatat',
        'warranty.claimed' => 'Klaim garansi dibuat',
        'warranty.claim_valid' => 'Klaim garansi valid (gratis)',
        'warranty.claim_invalid' => 'Klaim garansi tidak valid',
        'stock_transfer.sent' => 'Transfer stok dikirim',
        'stock_transfer.received' => 'Transfer stok diterima',
        'stock_transfer.cancelled' => 'Transfer stok dibatalkan',
        'report.exported' => 'Laporan keuangan diekspor (CSV)',
        'report.printed' => 'Laporan keuangan dicetak',
        'report.inventory_exported' => 'Laporan inventori diekspor (CSV)',
        'branch.activated' => 'Cabang diaktifkan',
        'branch.deactivated' => 'Cabang dinonaktifkan',
        'branch.address_updated' => 'Alamat cabang diubah',
        'account.created' => 'Akun toko dibuat',
        'account.password_reset' => 'Password akun di-reset Owner',
        'account.password_changed' => 'Password diganti pemilik akun',
        'account.activated' => 'Akun diaktifkan',
        'account.deactivated' => 'Akun dinonaktifkan',
        'account.two_factor_enabled' => '2FA dipasang',
        'account.two_factor_recovery_used' => 'Masuk memakai kode cadangan 2FA',
        'account.two_factor_codes_regenerated' => 'Kode cadangan 2FA dibuat ulang',
        'account.session_ended' => 'Satu perangkat akun toko dikeluarkan Owner',
        'account.other_sessions_ended' => 'Perangkat lain dikeluarkan Owner',
        'account.two_factor_reset' => '2FA dimatikan lewat artisan',
    ];

    /** @var array<string, string> */
    public const GROUPS = [
        'device_access' => 'Akses perangkat',
        'diagnosis' => 'Diagnosis',
        'quote' => 'Penawaran',
        'payment' => 'Pembayaran',
        'handover' => 'Serah terima',
        'supplier_return' => 'Retur supplier',
        'warranty' => 'Garansi',
        'stock_transfer' => 'Transfer stok',
        'report' => 'Laporan',
        'branch' => 'Cabang',
        'account' => 'Akun',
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
