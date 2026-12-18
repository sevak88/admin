# webtop-us/admin

This project uses `webtop-us/admin`, a CRUD admin for Eloquent models. You describe each model in a PHP resource class, and the package provides the login, a JSON API and a compiled Vue interface at `/admin`. Full documentation: https://admin.webtop.us/docs/

## Where things live

| What | Where |
| --- | --- |
| Resources, one per model | `app/Admin/*Resource.php`, found automatically. Subfolders are not scanned: register those with `Admin::resources([...])` in `app/Providers/AdminServiceProvider.php` |
| Dashboard widgets | `app/Admin/Dashboard.php`, extending `WebtopUs\Admin\Dashboard` |
| Access rules | A Laravel policy per model, such as `app/Policies/PostPolicy.php` |
| Settings | `config/admin.php`, read through `config('admin.*')` |
| Published views, language files and Vue components | `resources/views/vendor/admin`, `lang/vendor/admin`, `resources/admin` |

## Rules

1. **Generate, then edit.** Start a resource with `php artisan admin:resource Post`, which reads the table and also creates the policy. Start a new field type with `php artisan admin:field StarRating`. Never write either from scratch when the command can.
2. **Every model needs a policy.** A model without one is denied, and the admin shows nothing for it, unless admin roles are turned on and grant it. Policies type-hint `WebtopUs\Admin\Models\AdminUser`, never the app's `User`. A generated policy allows every admin, so tighten it when admins need different access.
3. **The admin has its own users.** Admins log in on the `admin` guard from the `admin_users` table. Never use the `web` guard or `App\Models\User` for admin access. On admin routes `request()->user()` is the admin; outside them, such as in queued jobs, pass the admin along. Create a login with `php artisan admin:make-user`.
4. **Only declared fields are read or written.** An attribute that no field in `fields()` names cannot be saved from the admin. `columns()` is display only and never makes an attribute writable.
5. **A field's attribute is the snake-cased label.** `Text::make('Meta Title')` reads `meta_title`. Pass the attribute when it differs: `Text::make('Headline', 'title')`.
6. **Put validation on the field.** Use `rules()`, `creationRules()` and `updateRules()`. A closure gets the record, for unique rules: `->rules(fn (?Model $record): array => [Rule::unique('posts')->ignore($record)])`.
7. **Narrow records in `query()`.** Override `Resource::query()` to scope what a resource shows. Records outside it are a 404 everywhere, including actions and exports.
8. **Use `deniedActions()` to switch an action off for everyone**, such as `RecordAction::Delete`, and the policy when it depends on the admin or the record.
9. **Never edit `vendor/webtop-us/admin` or `public/vendor/admin`.** Change behaviour through the resource, config, published views or language files. After updating the package, run `php artisan admin:install`, which is safe to repeat.
10. **No Node build is needed** unless you publish a field, screen part or widget, generate a field with `admin:field`, or write a Vue screen with `admin:view`. Those compile with `npx vite build --config resources/admin/vite.config.js`.
11. **Interface text belongs in language files** under `lang/vendor/admin/{locale}`, not in Vue or Blade.
12. **Look before you change, check after.** `php artisan admin:inspect {resource}` shows a resource as the app really has it: fields, rules, columns, filters, actions and policy. After a change, run `php artisan admin:doctor` and fix every error it reports before you finish.

## A resource

```php
namespace App\Admin;

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Resource;

class PostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'max:255'])->sortable()->searchable(),
            Select::make('Status')->options(['draft' => 'Draft', 'published' => 'Published'])->rules(['required']),
            BelongsTo::make('Category')->resource(CategoryResource::class),
            Textarea::make('Body')->hideFromIndex(),
        ];
    }
}
```

Fields show on the list, the detail page and the form unless hidden with `hideFromIndex()`, `hideFromDetail()`, `hideWhenCreating()` or `hideWhenUpdating()`. `icon()` takes any Lucide icon name.

## Commands

| Command | Use |
| --- | --- |
| `admin:install` | First setup, and after every package update |
| `admin:resource {Model}` | A resource and policy from the model's table. `--model=` for models outside `App\Models` |
| `admin:field {Name}` | A new field type: a PHP class and a Vue component |
| `admin:view {path}` | A screen of your own, named in a resource's `views()`: `orders/Show.vue` for Vue, `admin.orders.show` for Blade |
| `admin:publish {item}` | Copy one view, language file, field, screen part or widget to customise. `--list` shows them all |
| `admin:make-user` | Create an admin login. `--super` gives the super role |
| `admin:roles` | Give every current admin the super role before turning roles on |
| `admin:reset-two-factor {email}` | Turn off two-factor login for one admin who lost their codes |
| `admin:inspect {resource?}` | Describe the resources, or one in full. `--json` for every detail |
| `admin:doctor` | Find set-up problems and explain each one. Exits with an error code, so it suits CI. `--strict` fails on warnings too |
| `admin:ai` | Write these guidelines and the skill for agents Laravel Boost does not set up. Not needed with Boost |

## Before writing more

For fields, relationships, form layout, conditions, filters, actions, exports, the dashboard, roles and customising, use the `webtop-us-admin` skill if it is installed, or the matching page of https://admin.webtop.us/docs/. Do not guess method names: each field type accepts only its own options, and unknown icon names and misconfigured fields throw when the admin loads.
