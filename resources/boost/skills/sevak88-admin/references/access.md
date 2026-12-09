# Access

## Who gets in

1. **A login on the `admin` guard**, from the `admin_users` table and the `Sevak88\Admin\Models\AdminUser` model. App users on the `web` guard cannot log in to the admin, and logging out of one never logs out the other.
2. **A verified email**, while `registration.email_verification` is on.
3. **The `viewAdmin` gate.** By default it accepts any `AdminUser`. Define your own to narrow it:

```php
Gate::define('viewAdmin', fn (AdminUser $user): bool => $user->email !== 'suspended@example.com');
```

4. **Roles**, when turned on, then **the model's policy** for each action.

Create logins with `php artisan admin:make-user`. Registration is off by default, `ADMIN_REGISTRATION=true` turns it on, and new accounts pass the default gate, so restrict the gate and policies first.

## Policies

Each model in the admin needs a policy whose methods take `AdminUser`. Without roles, a model with no policy is denied.

| Ability | Used for |
| --- | --- |
| `viewAny` | The list, relationship dropdowns, filters, exports, widgets, global search |
| `view` | The detail page |
| `create` | The create form, duplicating |
| `update` | The edit form, inline edits, reordering, and custom actions by default |
| `delete` | The delete button and `BulkAction::delete()` |
| `restore`, `forceDelete` | The recycle bin, for soft deleted models |

`deniedActions()` on the resource switches an action off for everyone. See [resources.md](resources.md#denying-actions-and-policies).

## Roles and permissions

Off by default. Turning them on for an app that already has admins:

```bash
php artisan admin:roles          # gives every current admin the super role
```

```env
ADMIN_ROLES=true
```

- Each resource gets permissions named `{uriKey}.{ability}`: `view` (covering `viewAny` and `view`), `create`, `update`, `delete`, and `restore` and `forceDelete` with soft deletes.
- An admin's permissions are the union of their roles. A super role grants everything, including resources added later.
- Roles add to policies: a model with a policy needs both the permission and the policy. A model with no policy is allowed by the permission alone.
- Roles are managed on a Roles screen, and given to admins on the Admin users screen, which roles turn on.
- `admin:make-user --super` gives the super role. The first account on a new install gets it too.
- An admin with no role can log in but sees nothing.

### Permissions of your own

```php
use Sevak88\Admin\Facades\Admin;
use Sevak88\Admin\Roles\Roles;

// In a service provider's boot()
Admin::permission('reports.export', 'Export reports');

// Anywhere
if (Roles::permits($adminUser, 'reports.export')) { ... }   // always true while roles are off
```

Names are two lowercase words joined by a dot, and must not clash with a resource's permissions. Use them in `canRun()` on actions and exports, and in `permission()` on widgets. With `ADMIN_DASHBOARD_PERMISSION=true`, the dashboard needs `dashboard.view`.

### Checking access in code

Use the resource, so roles, policies and `deniedActions()` all apply: `$resource->allows(RecordAction::Update, $record)`. Never call `Gate::allows('update', $record)` for admin access, which skips roles.

## Admin users

`ADMIN_USERS=true` adds an Admin users screen without roles. Roles turn it on by themselves. Without roles, a policy for the admin user model decides, or the `manageAdminUsers` gate, which accepts every admin by default.

## Other features

| Setting | Env | Default | Notes |
| --- | --- | --- | --- |
| `two_factor.enabled` | `ADMIN_TWO_FACTOR` | `false` | Admins turn on a second login step from their account page. `two_factor.method` is `authenticator` or `email`. `php artisan admin:reset-two-factor {email}` helps a locked out admin |
| `impersonation.enabled` | `ADMIN_IMPERSONATION` | `false` | Super admins log in as another admin from the Admin users screen. Needs roles |
| `logs.enabled` | `ADMIN_LOGS` | `false` | A screen reading `storage/logs/*.log`, with the `viewAdminLogs` and `deleteAdminLogs` gates |
| `password_reset.enabled` | `ADMIN_PASSWORD_RESET` | `true` | Forgot password pages |
| `account.enabled` | `ADMIN_ACCOUNT` | `true` | The account page where admins change their name, email and password |

`FileManager` fields use the `manageAdminFiles` gate for creating folders and moving, copying and deleting library files.

## Using your own user model

Setting `user_model` in `config/admin.php` to another class makes the default gates refuse everyone until you define `viewAdmin` yourself, plus `manageAdminFiles` and the log gates if you use them. For roles, the model needs the `HoldsAdminRoles` interface and the `HasAdminRoles` trait, and for two-factor login the `two_factor_*` columns. Prefer keeping `AdminUser`.
