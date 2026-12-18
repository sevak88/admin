<?php

namespace WebtopUs\Admin\Roles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Backups\Backups;
use WebtopUs\Admin\Logs\LogFiles;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Roles and permissions, from `admin.roles.enabled`.
 *
 * A permission is a resource's URI key and an ability, such as `posts.update`,
 * or one of the global permissions, such as `files.manage`. Names come from the
 * registered resources, so roles store only the names they grant.
 */
final class Roles
{
    /** Creating folders, and moving, copying and deleting library files, the `manageAdminFiles` gate. */
    public const string MANAGE_FILES = 'files.manage';

    /** Opening the dashboard, required only while `admin.roles.dashboard_permission` is on. */
    public const string VIEW_DASHBOARD = 'dashboard.view';

    /** Opening the log files screen and downloading files, the `viewAdminLogs` gate, offered while `admin.logs.enabled` is on. */
    public const string VIEW_LOGS = 'logs.view';

    /** Deleting log files, the `deleteAdminLogs` gate, offered while `admin.logs.enabled` is on. */
    public const string DELETE_LOGS = 'logs.delete';

    /** Opening the backups screen and downloading backups, the `viewAdminBackups` gate, offered while `admin.backups.enabled` is on. */
    public const string VIEW_BACKUPS = 'backups.view';

    /** Starting a backup, the `createAdminBackups` gate, offered while `admin.backups.enabled` is on. */
    public const string CREATE_BACKUPS = 'backups.create';

    /** Deleting backups, the `deleteAdminBackups` gate, offered while `admin.backups.enabled` is on. */
    public const string DELETE_BACKUPS = 'backups.delete';

    /**
     * Permissions of the admin itself, which hosts cannot declare again.
     *
     * @var list<string>
     */
    public const array BUILT_IN_PERMISSIONS = [self::MANAGE_FILES, self::VIEW_DASHBOARD, self::VIEW_LOGS, self::DELETE_LOGS, self::VIEW_BACKUPS, self::CREATE_BACKUPS, self::DELETE_BACKUPS];

    /**
     * The abilities a resource permission can name, in the order the grid shows them.
     * `viewAny` and `view` share `view`, so listing and reading are one choice.
     *
     * @var list<string>
     */
    public const array ABILITIES = ['view', 'create', 'update', 'delete', 'restore', 'forceDelete'];

    public static function isEnabled(): bool
    {
        return (bool) config('admin.roles.enabled');
    }

    /**
     * Whether the user model has roles, through HoldsAdminRoles and the HasAdminRoles trait.
     *
     * @phpstan-assert-if-true HoldsAdminRoles $user
     */
    public static function supports(mixed $user): bool
    {
        return $user instanceof HoldsAdminRoles;
    }

    public static function isSuperAdmin(mixed $user): bool
    {
        return self::supports($user) && $user->isSuperAdmin();
    }

    /**
     * Whether the user's roles grant the permission. A user model without roles is refused, so it fails closed.
     */
    public static function grants(mixed $user, string $permission): bool
    {
        return self::supports($user) && $user->hasAdminPermission($permission);
    }

    /**
     * Whether the user holds a permission that is not a resource's, such as `files.manage` or one the host declared.
     *
     * Always true while roles are off, because nothing is limited by roles then.
     */
    public static function permits(mixed $user, string $permission): bool
    {
        return ! self::isEnabled() || self::grants($user, $permission);
    }

    /**
     * Whether the dashboard needs `dashboard.view`, which only applies while roles are on.
     */
    public static function requiresDashboardPermission(): bool
    {
        return self::isEnabled() && (bool) config('admin.roles.dashboard_permission');
    }

    /**
     * Whether the name is a global permission: one built into the admin or declared by the host.
     */
    public static function isGlobalPermission(string $permission): bool
    {
        return in_array($permission, self::BUILT_IN_PERMISSIONS, true) || app(Admin::class)->declaresPermission($permission);
    }

    /**
     * The permission a policy ability needs on a resource, or null for an ability no permission names.
     */
    public static function permissionFor(AdminResource $resource, string $ability): ?string
    {
        $ability = $ability === 'viewAny' ? 'view' : $ability;

        return in_array($ability, self::ABILITIES, true) ? $resource::uriKey().'.'.$ability : null;
    }

    /**
     * Every permission a role can grant, grouped as the grid shows them: one group per resource, then the global ones.
     *
     * A resource offers the abilities it does not deny, and restore and permanent delete only with soft deletes.
     * The global group holds the file library, the dashboard while it needs a permission, the log files while they are on, and the host's own permissions.
     *
     * @return list<array{key: string, label: string, icon: string|null, permissions: list<array{key: string, ability: string, label: string}>}>
     */
    public static function catalogue(): array
    {
        $groups = [];

        foreach (app(Admin::class)->registeredResources() as $resource) {
            $denied = array_map(fn (RecordAction $action): string => $action->value, $resource->deniedActions());
            $abilities = array_filter(self::ABILITIES, fn (string $ability): bool => match ($ability) {
                'view' => true,
                'restore', 'forceDelete' => $resource->showsTrashedRecords() && ! in_array($ability, $denied, true),
                default => ! in_array($ability, $denied, true),
            });

            $groups[] = [
                'key' => $resource::uriKey(),
                'label' => $resource->label(),
                'icon' => $resource->icon(),
                'permissions' => array_values(array_map(fn (string $ability): array => [
                    'key' => $resource::uriKey().'.'.$ability,
                    'ability' => $ability,
                    'label' => __('admin::ui.permission_'.$ability),
                ], $abilities)),
            ];
        }

        $groups[] = [
            'key' => 'global',
            'label' => __('admin::ui.permissions_global'),
            'icon' => null,
            'permissions' => self::globalPermissions(array_merge(...array_map(
                fn (array $group): array => array_column($group['permissions'], 'key'),
                $groups,
            ))),
        ];

        return $groups;
    }

    /**
     * @param  list<string>  $resourcePermissions
     * @return list<array{key: string, ability: string, label: string}>
     *
     * @throws LogicException When the host declared a permission a resource already grants.
     */
    private static function globalPermissions(array $resourcePermissions): array
    {
        $permissions = [
            ['key' => self::MANAGE_FILES, 'ability' => 'manage', 'label' => __('admin::ui.permission_manage_files')],
        ];

        if (self::requiresDashboardPermission()) {
            $permissions[] = ['key' => self::VIEW_DASHBOARD, 'ability' => 'view', 'label' => __('admin::ui.permission_view_dashboard')];
        }

        if (LogFiles::isEnabled()) {
            $permissions[] = ['key' => self::VIEW_LOGS, 'ability' => 'view', 'label' => __('admin::ui.permission_view_logs')];
            $permissions[] = ['key' => self::DELETE_LOGS, 'ability' => 'delete', 'label' => __('admin::ui.permission_delete_logs')];
        }

        if (Backups::isEnabled()) {
            $permissions[] = ['key' => self::VIEW_BACKUPS, 'ability' => 'view', 'label' => __('admin::ui.permission_view_backups')];
            $permissions[] = ['key' => self::CREATE_BACKUPS, 'ability' => 'create', 'label' => __('admin::ui.permission_create_backups')];
            $permissions[] = ['key' => self::DELETE_BACKUPS, 'ability' => 'delete', 'label' => __('admin::ui.permission_delete_backups')];
        }

        foreach (app(Admin::class)->declaredPermissions() as $name => $label) {
            if (in_array($name, $resourcePermissions, true)) {
                throw new LogicException("The permission [{$name}] belongs to a resource, so it cannot be declared with Admin::permission(). Use another name.");
            }

            $permissions[] = ['key' => $name, 'ability' => substr($name, (int) strrpos($name, '.') + 1), 'label' => $label];
        }

        return $permissions;
    }

    /**
     * Every permission name in the catalogue.
     *
     * @return list<string>
     */
    public static function permissionNames(): array
    {
        return array_merge(...array_map(
            fn (array $group): array => array_column($group['permissions'], 'key'),
            self::catalogue(),
        ));
    }

    /**
     * The permissions the user may hand to a role or, through roles, to another admin: every one for a super admin, else their own.
     *
     * @return list<string>
     */
    public static function grantableBy(mixed $user): array
    {
        if (self::isSuperAdmin($user)) {
            return self::permissionNames();
        }

        return self::supports($user) ? array_values(array_intersect(self::permissionNames(), $user->adminPermissions())) : [];
    }

    /**
     * Whether the user may hand the role to an admin, or edit it: a super role only by a super admin, else only within their own permissions.
     */
    public static function canGrantRole(mixed $user, AdminRole $role): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }

        return ! $role->is_super && array_diff($role->permissionNames(), self::grantableBy($user)) === [];
    }

    /**
     * The keys of admins holding a super role, optionally leaving one role out, as if it were deleted or no longer super.
     *
     * @return list<string>
     */
    public static function superAdminKeys(?AdminRole $exceptRole = null): array
    {
        $query = AdminRole::query()->where('is_super', true);

        if ($exceptRole !== null && $exceptRole->exists) {
            $query->whereKeyNot($exceptRole->getKey());
        }

        $roleKeys = $query->pluck('id');

        return array_values(DB::table('admin_role_user')
            ->whereIn('admin_role_id', $roleKeys)
            ->distinct()
            ->pluck('admin_user_id')
            ->map(fn (mixed $key): string => (string) $key)
            ->all());
    }

    /**
     * The first super role, or a new one named Super admin when there is none.
     */
    public static function superRole(): AdminRole
    {
        $role = AdminRole::query()->where('is_super', true)->oldest('id')->first();

        if ($role !== null) {
            return $role;
        }

        return AdminRole::query()->create([
            'name' => self::freeRoleName(__('admin::ui.role_is_super')),
            'is_super' => true,
            'permissions' => [],
        ]);
    }

    /**
     * Give the admin the super role, keeping their other roles.
     */
    public static function giveSuperRole(Model $user): void
    {
        DB::table('admin_role_user')->insertOrIgnore([
            'admin_role_id' => self::superRole()->getKey(),
            'admin_user_id' => $user->getKey(),
        ]);

        $user->unsetRelation('adminRoles');
    }

    /**
     * Whether the roles tables exist, so commands can run before the migration.
     */
    public static function hasTables(): bool
    {
        return Schema::hasTable('admin_roles') && Schema::hasTable('admin_role_user');
    }

    private static function freeRoleName(string $name): string
    {
        $candidate = $name;

        for ($number = 2; AdminRole::query()->where('name', $candidate)->exists(); $number++) {
            $candidate = "{$name} {$number}";
        }

        return $candidate;
    }

    /**
     * Whether another admin than this one keeps a super role, so this one may lose theirs.
     */
    public static function hasOtherSuperAdmin(Model $user): bool
    {
        return array_diff(self::superAdminKeys(), [(string) $user->getKey()]) !== [];
    }
}
