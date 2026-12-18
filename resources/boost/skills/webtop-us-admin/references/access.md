# Access

Full guides: [Who can do what](https://admin.webtop.us/docs/crud/access.html), [Roles and permissions](https://admin.webtop.us/docs/access/roles.html), [Admin users and Log in as](https://admin.webtop.us/docs/access/admin-users.html), [Two-factor login](https://admin.webtop.us/docs/access/two-factor.html), [The account page](https://admin.webtop.us/docs/access/account.html), [Login pages](https://admin.webtop.us/docs/access/login-pages.html), [Log files](https://admin.webtop.us/docs/panel/logs.html).

## Who gets in

1. **A login on the `admin` guard**, from the `admin_users` table and the `WebtopUs\Admin\Models\AdminUser` model. App users on the `web` guard cannot log in to the admin, and logging out of one never logs out the other.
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

Turn them on only after `admin:roles`: while roles are on, an admin with no role can log in but sees an empty sidebar and dashboard. New installs ask in `admin:install`. Registration gives no role.

### How they combine with policies

- `Resource::permits()` is the one check. It needs the role's permission first, then the model's policy when there is one, so record rules such as "only your own posts" still apply. A model with no policy is allowed by the permission alone, so apps using roles need no policy per model.
- An admin's permissions are the union of their roles.
- A super role grants every permission, including those of resources added later. Policies still apply to super admins: a policy returning false refuses them too.
- Custom and bulk actions need the permission of the ability they name, `update` by default.

### Permission names

| Permission | Grants | Offered when |
| --- | --- | --- |
| `{uriKey}.view` | The list and detail page, covering `viewAny` and `view` | Always |
| `{uriKey}.create`, `{uriKey}.update`, `{uriKey}.delete` | The matching ability | Unless the ability is in the resource's `deniedActions()` |
| `{uriKey}.restore`, `{uriKey}.forceDelete` | The recycle bin | The resource has soft deletes |
| `admin-users.*`, `admin-roles.*` | The Admin users and Roles screens, as resources | Always, with roles |
| `files.manage` (`Roles::MANAGE_FILES`) | Creating folders, and moving, copying and deleting library files in `FileManager` | Always |
| `dashboard.view` (`Roles::VIEW_DASHBOARD`) | The dashboard. Admins without it open their first resource | `roles.dashboard_permission` is on |
| `logs.view`, `logs.delete` (`Roles::VIEW_LOGS`, `Roles::DELETE_LOGS`) | The log files screen | `logs.enabled` is on |
| `backups.view`, `backups.create`, `backups.delete` (`Roles::VIEW_BACKUPS`, `Roles::CREATE_BACKUPS`, `Roles::DELETE_BACKUPS`) | The backups screen: listing and downloading, starting a backup, deleting one | `backups.enabled` is on and spatie/laravel-backup is installed |

The `{uriKey}` is the resource's `uriKey()`, such as `posts`. Choosing roles for an admin on the Admin users screen also needs `admin-roles.view`.

### Permissions of your own

```php
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Roles\Roles;

// In a service provider's boot()
Admin::permission('reports.export', fn (): string => __('Export reports'));

// Anywhere
if (Roles::permits($adminUser, 'reports.export')) { ... }   // always true while roles are off
```

- Names are two lowercase slugs joined by a dot. A built-in name or another format throws `InvalidArgumentException`, and a name a resource already grants, such as `posts.view`, throws `LogicException` when the Roles screen is built.
- The label can be a string, or a closure so it follows the admin's language.
- They are listed in the Roles screen's global group, not in a resource's row.
- Use them in `canRun()` on actions and exports, `canSee()` on filters and widgets, and `permission()` on widgets.
- `Roles::permits()` is for these global names only. For a resource ability, use the resource, below.

### Checking access in code

Use the resource, so roles, policies and `deniedActions()` all apply: `$resource->allows(RecordAction::Update, $record)`. Never call `Gate::allows('update', $record)` for admin access, which skips roles.

On the user model, `isSuperAdmin()`, `hasAdminPermission($name)` and `adminPermissions()` read the roles directly, with no policy and ignoring whether roles are on.

### Roles in code

Roles are `WebtopUs\Admin\Models\AdminRole` rows with `name`, `is_super` and `permissions`, a list of permission names. To seed them:

```php
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Roles\Roles;

$editor = AdminRole::query()->create([
    'name' => 'Editor',
    'is_super' => false,
    'permissions' => ['posts.view', 'posts.create', 'posts.update', 'reports.export'],
]);   // names are not checked here: a misspelt one grants nothing

$admin->adminRoles()->attach($editor);
Roles::giveSuperRole($owner);   // the first super role, made if there is none
```

Roles load once per user instance, so call `$admin->unsetRelation('adminRoles')` before checking again in the same request. `admin:make-user --super` gives the super role from the command line, and the first account on a new install gets it too.

### What the screens refuse

The Roles and Admin users screens add rules against escalation. The last-super-admin rule binds super admins too:

- An admin who is not super can only grant permissions they hold, and only give, remove or edit roles whose permissions they all hold. Only super admins touch super roles or make a role super.
- An admin can only edit or delete admins whose every role they could give, so nobody resets a stronger admin's password.
- At least one admin keeps a super role: the last super role in use cannot be deleted or made ordinary, and the last super admin cannot lose it, be deleted, or delete their own account.
- Admins delete themselves only from the account page.

These rules live in the screens. Code that writes `AdminRole` rows or the `adminRoles()` pivot directly skips them, so check `Roles::canGrantRole($user, $role)` first when an admin's request decides what is written.

## Admin users

`ADMIN_USERS=true` adds an Admin users screen without roles. Roles turn it on by themselves. Without roles, a policy for the admin user model decides, or the `manageAdminUsers` gate, which accepts every admin by default.

## Cloudflare Turnstile

To stop bots on the auth pages, set both keys. No code or package is needed:

```env
ADMIN_TURNSTILE_SITE_KEY=...
ADMIN_TURNSTILE_SECRET_KEY=...
```

- Locally and in tests, use Cloudflare's test keys, which work on any domain: site key `1x00000000000000000000AA` with secret `1x0000000000000000000000000000000AA` always passes, and `2x00000000000000000000AB` with `2x0000000000000000000000000000000AA` always fails. Never use them in production, where `admin:doctor` reports them.
- In the app's own tests of these pages, set both keys to `null`, or fake `challenges.cloudflare.com/*` with `Http::fake()`.
- A published `views/login`, `views/register`, `views/forgot-password` or `views/reset-password` needs `<x-admin::auth.turnstile page="login" />`, with its own page name, above the button. Without it nobody can send the form.
- It fails closed: while Cloudflare cannot be reached, or the secret is wrong, nobody can log in, and the reason is in the log. Remove a key to turn it off.
- With a Content Security Policy, allow `https://challenges.cloudflare.com` in `script-src` and `frame-src`.

## Access settings

All in `config/admin.php`. The other settings are in [customising.md](customising.md#config).

| Setting | Env | Default | Notes |
| --- | --- | --- | --- |
| `registration.enabled` | `ADMIN_REGISTRATION` | `false` | Anyone can create an account on the admin's `register` page. Restrict the gate and policies first |
| `registration.email_verification` | `ADMIN_EMAIL_VERIFICATION` | `true` | Unverified admins cannot open the admin until they follow the emailed link. Applies to existing accounts too, and needs working mail |
| `password_reset.enabled` | `ADMIN_PASSWORD_RESET` | `true` | Forgot password pages. Needs working mail |
| `password_reset.expire` | | `60` | Minutes a reset link works |
| `turnstile.site_key` | `ADMIN_TURNSTILE_SITE_KEY` | `null` | Cloudflare Turnstile on the auth pages, on while both keys are set |
| `turnstile.secret_key` | `ADMIN_TURNSTILE_SECRET_KEY` | `null` | Its secret. Keep it in `.env` only |
| `turnstile.pages` | | All four | `login`, `register`, `forgot-password`, `reset-password` |
| `account.enabled` | `ADMIN_ACCOUNT` | `true` | The account page where admins change their name, email and password, and log out other browsers |
| `account.deletion` | `ADMIN_ACCOUNT_DELETION` | `true` | Admins may delete their own account there, unless it is the only one |
| `two_factor.enabled` | `ADMIN_TWO_FACTOR` | `false` | Admins turn on a second login step from their account page, with 8 recovery codes. Not required for everyone. `php artisan admin:reset-two-factor {email}` helps a locked out admin |
| `two_factor.method` | `ADMIN_TWO_FACTOR_METHOD` | `authenticator` | `authenticator` for an app, or `email`. Admins keep the method they set up when this changes |
| `two_factor.email_code_expire` | | `10` | Minutes an emailed code works |
| `users.enabled` | `ADMIN_USERS` | `false` | The Admin users screen. Roles turn it on by themselves |
| `users.resource` | | `AdminUserResource` | The screen's class. Replace it with your own class extending it. An `actions()` override must merge `parent::actions()`, or Log in as disappears |
| `roles.enabled` | `ADMIN_ROLES` | `false` | Roles and permissions, see above. Run `admin:roles` first |
| `roles.resource` | | `AdminRoleResource` | The Roles screen's class. Replace it with your own class extending it |
| `roles.dashboard_permission` | `ADMIN_DASHBOARD_PERMISSION` | `false` | The dashboard needs `dashboard.view`. Admins without it open their first resource |
| `impersonation.enabled` | `ADMIN_IMPERSONATION` | `false` | Super admins log in as another admin from the Admin users screen. Needs roles |
| `logs.enabled` | `ADMIN_LOGS` | `false` | A screen reading the `*.log` files of one folder, with the `viewAdminLogs` and `deleteAdminLogs` gates, and `logs.view` and `logs.delete` with roles. Off by default, because logs can hold secrets |
| `logs.directory` | | `storage_path('logs')` | The folder read. Subfolders are not listed |
| `logs.per_page` | | `50` | Entries loaded at a time |
| `backups.enabled` | `ADMIN_BACKUPS` | `false` | A screen listing the backups `spatie/laravel-backup` keeps on its disks, starting one on the queue, and downloading or deleting one, with the `viewAdminBackups`, `createAdminBackups` and `deleteAdminBackups` gates, and `backups.view`, `backups.create` and `backups.delete` with roles. Needs `composer require spatie/laravel-backup`; what a backup holds is set in its `config/backup.php`. Off by default, because a backup holds the whole database. There is no restore |
| `backups.connection` | `ADMIN_BACKUPS_CONNECTION` | `null` | The queue connection new backups run on, or the default. `sync` runs them while the admin waits |
| `backups.queue` | `ADMIN_BACKUPS_QUEUE` | `null` | The queue new backups run on, or the default |
| `system_info.enabled` | `ADMIN_SYSTEM_INFO` | `true` | The top bar's button showing versions, drivers, server limits and known vulnerabilities in the app's Composer packages, like `composer audit`, for every admin while roles are off, and only super admins while they are on |
| `system_info.check_updates` | `ADMIN_SYSTEM_INFO_UPDATES` | `true` | Whether that button also shows newer releases of Laravel and this package, asked from Packagist at most twice a day |

`FileManager` fields use the `manageAdminFiles` gate for creating folders and moving, copying and deleting library files.

## Using your own user model

Setting `user_model` in `config/admin.php` to another class makes the default gates refuse everyone until you define `viewAdmin` yourself, plus `manageAdminFiles` and the log gates if you use them. For roles, the model needs the `HoldsAdminRoles` interface and the `HasAdminRoles` trait, and for two-factor login the `two_factor_*` columns. Prefer keeping `AdminUser`.
