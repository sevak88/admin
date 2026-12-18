<?php

namespace WebtopUs\Admin\Roles;

/**
 * An admin user model with roles. AdminUser implements it with the HasAdminRoles trait,
 * and a swapped admin.user_model must do the same while admin.roles is on.
 */
interface HoldsAdminRoles
{
    public function isSuperAdmin(): bool;

    public function hasAdminPermission(string $permission): bool;

    /**
     * @return list<string>
     */
    public function adminPermissions(): array;
}
