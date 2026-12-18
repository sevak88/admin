<?php

namespace WebtopUs\Admin\Users;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use LogicException;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Email;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\AdminRoleResource;
use WebtopUs\Admin\Roles\Roles;

/**
 * The Admin users screen, registered while admin.users or admin.roles is on, from admin.users.resource.
 *
 * While admin.roles is off, a policy for the user model decides, or else the
 * manageAdminUsers gate, which allows every AdminUser by default. While it is
 * on, the admin-users permissions decide, a Roles field appears, and an admin
 * can only edit or delete admins whose roles they could hand out themselves,
 * so nobody takes over a stronger login. Either way, admins delete their own
 * account from the account page, and the last super admin cannot be deleted
 * or lose the super role. Super admins can log in as any other admin, see
 * Impersonation.
 */
class AdminUserResource extends AdminResource
{
    public static function model(): string
    {
        /** @var class-string<Model> */
        return config('admin.user_model');
    }

    public static function uriKey(): string
    {
        return 'admin-users';
    }

    public function label(): string
    {
        return __('admin::ui.admin_users');
    }

    public function singularLabel(): string
    {
        return __('admin::ui.admin_user');
    }

    public function icon(): string
    {
        return 'users';
    }

    public function title(Model $record): string
    {
        return (string) ($record->getAttribute('name') ?: $record->getAttribute('email'));
    }

    public function fields(): array
    {
        // The roles field is last, so filtering it out keeps the list keys.
        return array_filter([
            Text::make(__('admin::ui.account_name'), 'name')
                ->sortable()
                ->searchable()
                ->rules(['required', 'string', 'max:255']),
            Email::make(__('admin::ui.account_email'), 'email')
                ->sortable()
                ->searchable()
                ->rules(fn (?Model $record): array => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique((new (static::model()))->getTable(), 'email')->ignore($record?->getKey()),
                ]),
            Password::make(__('admin::ui.account_password'), 'password')
                ->rules([PasswordRule::min(8)])
                ->creationRules(['required'])
                ->withGenerator(24),
            $this->rolesField(),
        ]);
    }

    /**
     * The admin's roles while admin.roles is on and the Roles screen is a resource, which the field's options come from.
     */
    private function rolesField(): ?BelongsToMany
    {
        $rolesResource = config('admin.roles.resource') ?? AdminRoleResource::class;

        if (! Roles::isEnabled() || ! is_string($rolesResource) || ! is_subclass_of($rolesResource, AdminResource::class)) {
            return null;
        }

        return BelongsToMany::make(__('admin::ui.roles'), 'adminRoles')
            ->resource($rolesResource)
            ->rules(fn (?Model $record): array => [$this->rolesRule($record)]);
    }

    /**
     * Log in as: for super admins while admin.impersonation and roles are on, in each row's menu and on the admin's page.
     *
     * A class extending this one keeps it by merging parent::actions() into its own.
     */
    public function actions(): array
    {
        return [
            Action::make(__('admin::ui.impersonate'), 'impersonate')
                ->icon('log-in')
                ->ability(RecordAction::View)
                ->confirm(__('admin::ui.impersonate_confirm'))
                ->canRun(fn (Authenticatable $user): bool => Impersonation::canStart($user))
                ->visibleWhen(fn (Model $record): bool => Impersonation::canImpersonate(Auth::user(), $record))
                ->handle(function (?Model $record): ActionResult {
                    if (! $record instanceof Authenticatable) {
                        throw new LogicException('Log in as needs an admin user record.');
                    }

                    Impersonation::start(request(), $record);

                    return ActionResult::redirect(route('admin.app'));
                }),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }

    public function permits(string $ability, ?Model $record = null, ?Authenticatable $user = null): bool
    {
        $user ??= Auth::user();

        if (! $this->allowsByRoleOrGate($ability, $record, $user)) {
            return false;
        }

        if ($record === null || ! in_array($ability, ['update', 'delete', 'forceDelete'], true)) {
            return true;
        }

        if (Roles::isEnabled() && ! $this->canGrantRolesOf($user, $record)) {
            return false;
        }

        if ($ability === 'update') {
            return true;
        }

        $isSelf = $user instanceof Model && $user->is($record);

        if ($isSelf) {
            return false;
        }

        return ! Roles::isEnabled() || ! Roles::isSuperAdmin($record) || Roles::hasOtherSuperAdmin($record);
    }

    /**
     * Roles, or a policy for the user model, as for any resource. Without either, the manageAdminUsers gate.
     */
    private function allowsByRoleOrGate(string $ability, ?Model $record, ?Authenticatable $user): bool
    {
        if (Roles::isEnabled() || Gate::getPolicyFor(static::model()) !== null) {
            return parent::permits($ability, $record, $user);
        }

        return Gate::forUser($user)->allows('manageAdminUsers');
    }

    /**
     * Whether every role the admin holds is one the user could hand out.
     */
    private function canGrantRolesOf(mixed $user, Model $record): bool
    {
        foreach ($this->rolesOf($record) as $role) {
            if (! Roles::canGrantRole($user, $role)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Each role added or removed must be the user's to give, and the last super admin keeps a super role.
     */
    private function rolesRule(?Model $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $chosenKeys = array_map('strval', array_filter(is_array($value) ? $value : [], fn (mixed $key): bool => is_int($key) || is_string($key)));
            $current = $record === null ? [] : $this->rolesOf($record);
            $currentKeys = array_map(fn (AdminRole $role): string => (string) $role->getKey(), $current);

            $changedKeys = array_merge(array_diff($chosenKeys, $currentKeys), array_diff($currentKeys, $chosenKeys));
            $changed = AdminRole::query()->whereKey($changedKeys)->get();

            foreach ($changed as $role) {
                if (! Roles::canGrantRole(Auth::user(), $role)) {
                    $fail(__('admin::ui.role_not_yours', ['role' => $role->name]));

                    return;
                }
            }

            $keepsSuper = AdminRole::query()->whereKey($chosenKeys)->where('is_super', true)->exists();

            if ($record !== null && Roles::isSuperAdmin($record) && ! $keepsSuper && ! Roles::hasOtherSuperAdmin($record)) {
                $fail(__('admin::ui.role_last_super'));
            }
        };
    }

    /**
     * @return list<AdminRole>
     */
    private function rolesOf(Model $record): array
    {
        if (! method_exists($record, 'adminRoles')) {
            return [];
        }

        /** @var list<AdminRole> */
        return $record->adminRoles()->get()->all();
    }
}
