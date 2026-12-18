<?php

namespace WebtopUs\Admin\Roles;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Permissions;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Resource;

/**
 * The Roles screen, registered while admin.roles is on, from admin.roles.resource.
 *
 * Beyond the role permissions, a super role can only be changed by a super admin,
 * other admins can only change roles within their own permissions, and the last
 * super role that someone holds cannot be removed or made ordinary.
 */
class AdminRoleResource extends Resource
{
    public static function model(): string
    {
        return AdminRole::class;
    }

    public static function uriKey(): string
    {
        return 'admin-roles';
    }

    public function label(): string
    {
        return __('admin::ui.roles');
    }

    public function singularLabel(): string
    {
        return __('admin::ui.role');
    }

    public function icon(): string
    {
        return 'shield';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make(__('admin::ui.role_name'), 'name')
                ->sortable()
                ->searchable()
                ->rules(fn (?Model $record): array => [
                    'required',
                    'string',
                    'max:191',
                    Rule::unique('admin_roles', 'name')->ignore($record?->getKey()),
                ]),
            Boolean::make(__('admin::ui.role_is_super'), 'is_super')
                ->help(__('admin::ui.role_is_super_help'))
                ->rules(fn (?Model $record): array => [$this->superFlagRule($record)]),
            Permissions::make(__('admin::ui.permissions'), 'permissions')->hideFromIndex(),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }

    public function permits(string $ability, ?Model $record = null, ?Authenticatable $user = null): bool
    {
        $user ??= Auth::user();

        if (! parent::permits($ability, $record, $user)) {
            return false;
        }

        if (! $record instanceof AdminRole || ! in_array($ability, ['update', 'delete'], true)) {
            return true;
        }

        if (! Roles::canGrantRole($user, $record)) {
            return false;
        }

        return $ability !== 'delete' || ! $this->removesLastSuperAdmin($record);
    }

    /**
     * Only a super admin may make a role super, and the last super role held by someone stays super.
     */
    private function superFlagRule(?Model $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $isSuper = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            $wasSuper = $record instanceof AdminRole && $record->is_super;

            if ($isSuper && ! $wasSuper && ! Roles::isSuperAdmin(Auth::user())) {
                $fail(__('admin::ui.role_super_only'));

                return;
            }

            if (! $isSuper && $wasSuper && $this->removesLastSuperAdmin($record)) {
                $fail(__('admin::ui.role_last_super'));
            }
        };
    }

    /**
     * Whether nobody would hold a super role without this one, while somebody holds it now.
     */
    private function removesLastSuperAdmin(AdminRole $role): bool
    {
        return $role->is_super && Roles::superAdminKeys($role) === [] && Roles::superAdminKeys() !== [];
    }
}
