<?php

namespace WebtopUs\Admin\Models\Concerns;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use WebtopUs\Admin\Models\AdminRole;

/**
 * Roles for an admin user model. AdminUser uses it, and a swapped admin.user_model must too while admin.roles is on.
 *
 * Roles load once per model instance, so the many checks of one request run one query.
 *
 * @mixin Model
 */
trait HasAdminRoles
{
    public static function bootHasAdminRoles(): void
    {
        static::deleting(function (Model $user): void {
            /** @var Model&self $user */
            $user->adminRoles()->detach();
        });
    }

    /**
     * @return BelongsToMany<AdminRole, $this>
     */
    public function adminRoles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRole::class, 'admin_role_user', 'admin_user_id', 'admin_role_id');
    }

    /**
     * Whether one of the admin's roles grants everything.
     */
    public function isSuperAdmin(): bool
    {
        return $this->loadedAdminRoles()->contains(fn (AdminRole $role): bool => $role->is_super);
    }

    /**
     * Whether one of the admin's roles grants the permission, or grants everything.
     */
    public function hasAdminPermission(string $permission): bool
    {
        return $this->isSuperAdmin() || in_array($permission, $this->adminPermissions(), true);
    }

    /**
     * Every permission name the admin's roles grant together.
     *
     * @return list<string>
     */
    public function adminPermissions(): array
    {
        return array_values(array_unique($this->loadedAdminRoles()->flatMap(
            fn (AdminRole $role): array => $role->permissionNames(),
        )->all()));
    }

    /**
     * @return Collection<int, AdminRole>
     */
    private function loadedAdminRoles(): Collection
    {
        $this->loadMissing('adminRoles');

        /** @var Collection<int, AdminRole> */
        return $this->getRelation('adminRoles');
    }
}
