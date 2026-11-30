<?php

namespace App\Filament\Concerns;

/**
 * Each admin resource belongs to a module permission (see PlatformSeeder::rolesAndPermissions).
 * Staff see only what their role allows; super admins see everything.
 */
trait HasModulePermission
{
    use TranslatesModelLabels;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user && ($user->hasRole('super_admin') || $user->can(static::$permission));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }
}
