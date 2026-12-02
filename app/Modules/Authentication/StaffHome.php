<?php

namespace App\Modules\Authentication;

use App\Modules\Users\Enums\Role;
use App\Modules\Users\Models\User;

/**
 * Menentukan halaman tujuan staf berdasarkan role (portal login tunggal).
 */
final class StaffHome
{
    /**
     * Role => [nama route dashboard, prefix URL area].
     */
    private const AREAS = [
        'admin' => ['admin.dashboard', '/admin'],
        'teknisi' => ['teknisi.dashboard', '/teknisi'],
        'owner' => ['owner.dashboard', '/owner'],
    ];

    public static function url(User $user): string
    {
        return route(self::AREAS[$user->role->value][0]);
    }

    /**
     * URL tujuan yang semula diminta (url.intended) dipakai hanya jika
     * berada di area role pengguna; selain itu ke dashboard role-nya.
     */
    public static function intendedOr(User $user, ?string $intended): string
    {
        if ($intended !== null && self::belongsToArea($user->role, $intended)) {
            return $intended;
        }

        return self::url($user);
    }

    private static function belongsToArea(Role $role, string $url): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $prefix = self::AREAS[$role->value][1];

        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
