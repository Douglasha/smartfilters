<?php

namespace GlpiPlugin\Smartfilters;

use Session;

final class Rights
{
    public const RIGHT_NAME = 'plugin_smartfilters_access';

    public static function canView(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_NAME, READ);
    }

    public static function canConfigure(): bool
    {
        return self::isSuperAdmin()
            || Session::haveRight(self::RIGHT_NAME, UPDATE);
    }

    public static function isSuperAdmin(): bool
    {
        $profile = $_SESSION['glpiactiveprofile'] ?? [];
        $name = is_array($profile) ? (string) ($profile['name'] ?? '') : '';
        $normalized = preg_replace('/[^a-z]/', '', strtolower($name));
        $profileId = is_array($profile) ? (int) ($profile['id'] ?? 0) : 0;
        return $normalized === 'superadmin' || $profileId === 4;
    }

    public static function currentUserId(): int
    {
        return (int) Session::getLoginUserID();
    }

    /** @return list<int> */
    public static function currentUserGroupIds(): array
    {
        $groups = $_SESSION['glpigroups'] ?? [];
        if (!is_array($groups)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $groups),
            static fn(int $id): bool => $id > 0
        )));
        sort($ids);
        return $ids;
    }
}
