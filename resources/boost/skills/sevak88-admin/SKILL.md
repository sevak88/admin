---
name: sevak88-admin
description: Builds and changes admin screens made with the sevak88/admin Laravel package. Use when creating or editing resource classes in app/Admin, fields, custom field types, relationships, form layout, conditional or dependent fields, list filters, custom or bulk actions, exports, duplicating, reordering by hand, nested parent and child records such as menus or category trees, the audit log, soft deletes, dashboard widgets, admin roles and permissions, login pages and Cloudflare Turnstile, replacing a resource's list, create, show or edit page with a custom Vue or Blade view, or when customising the admin's views, fields, screen parts, languages and branding.
---

# Building with sevak88/admin

`sevak88/admin` turns Eloquent models into an admin at `/admin`. Each model gets a resource class in `app/Admin` that lists its fields, and the package builds the list, detail page, forms and JSON API from it. The admin has its own login, separate from the app's users.

Documentation for people: https://admin.webtop.us/docs/

## Workflow

1. **Start from the generator.** `php artisan admin:resource Post` reads the `posts` table and writes `app/Admin/PostResource.php` and `app/Policies/PostPolicy.php`. Use `--model=App\Domain\Post` for models outside `App\Models`. It skips `_id` columns and password-like columns, and prints the `BelongsTo` fields to add by hand.
2. **Check the policy.** Every model shown in the admin needs a policy whose methods type-hint `Sevak88\Admin\Models\AdminUser`. A missing policy means the resource is denied, not open, unless admin roles are on and grant it. A generated policy returns `true` everywhere.
3. **Edit the fields.** Pick field types from [references/fields.md](references/fields.md). Upload columns and HTML columns are generated as `Text` and `Textarea`, so switch them to `File`, `Image` or `RichText`.
4. **Add behaviour** with the resource methods below, each off until the resource returns something.
5. **Check it.** Run `php artisan admin:doctor`. It builds every resource's definition, so a misconfiguration that would throw a `LogicException` or `InvalidArgumentException` in the browser is reported with its message. It also finds missing policies and policy methods, sorted or searched columns the table lacks, relationship methods the model lacks, unregistered related resources, and stale assets. Fix every error, then open the resource in the admin.

Before changing an existing resource, run `php artisan admin:inspect {resource}`, or add `--json` for every detail, to see its fields, rules, columns, filters and actions as the app really has them.

## What to read

| Task | Read |
| --- | --- |
| Resource class: labels, title, icon, sidebar groups, list columns, scoping with `query()`, search, page sizes, denying actions | [references/resources.md](references/resources.md) |
| Choosing a field type and its options, validation, visibility | [references/fields.md](references/fields.md) |
| `BelongsTo`, `BelongsToMany` with pivot values, `HasMany`, `HasOne`, polymorphic and through relationships | [references/relationships.md](references/relationships.md) |
| Tabs, sections and columns, fields shown by condition, choices that follow another field, translatable fields | [references/forms.md](references/forms.md) |
| Buttons that run code, bulk actions, action forms, inline editing, exports, duplicating, reordering and nesting, history, recycle bin, global search | [references/actions.md](references/actions.md) |
| List filters | [references/filters.md](references/filters.md) |
| Dashboard widgets: metrics, charts, record lists, progress, tables, notes, shortcuts | [references/dashboard.md](references/dashboard.md) |
| Admin logins, the `viewAdmin` gate, roles and permissions, permission names, seeding roles in code, admin users, two-factor login, Cloudflare Turnstile on the login pages, log files, backups | [references/access.md](references/access.md) |
| Config, commands, publishing views and components, custom field types and their Vue components, the `window.Admin` API, whole screens of your own in Vue or Blade, screen parts and slots, languages, branding | [references/customising.md](references/customising.md) |
| What the package does not do, and the workaround for each | [references/limits.md](references/limits.md) |

## Rules that prevent most mistakes

- **Replace a screen last.** For one extra element use a slot point, for a button an action, and for layout the form layout. Use `views()` when the page itself must differ, such as a welcome page before the create form, and draw `<slot />` to keep the admin's screen inside it. See [references/customising.md](references/customising.md#screens-of-your-own).
- **Only declared fields are written.** The field list is the allow-list, so the model needs no `$fillable` for them, and an attribute no field declares cannot be saved from the admin. `columns()`, exports and `Computed` are display only.
- **The attribute is the snake-cased label**, `Text::make('Meta Title')` reads `meta_title`. For relationships the attribute is the relationship method's name: `BelongsTo::make('Category')` calls `category()`.
- **Scope in `query()`, not in fields.** Records outside a resource's `query()` are a 404 everywhere, and relationship fields, filters and widgets read related records through the related resource's `query()` too. Never replace that with an `exists` rule.
- **Use the admin user.** Policies, gates and callbacks receive `AdminUser`, or the configured `admin.user_model`, never `App\Models\User`. On admin routes the admin guard is the default, so `request()->user()` is the admin. Outside them, such as in queued jobs, it is not, so pass the admin along. In a widget, read `$this->viewer`.
- **Do not guess.** Each field type accepts only its own options, and icon names must be Lucide names. When a method is not in these references, check the class in `vendor/sevak88/admin/src` before using it. Before promising a feature, check [references/limits.md](references/limits.md).
- **Never edit `vendor/sevak88/admin` or `public/vendor/admin`.** Publish what you need to change, see [references/customising.md](references/customising.md).
- **Interface text** goes in `lang/vendor/admin/{locale}`. Field and resource labels are your own text, so translate them with `__()` in the resource when the app is multilingual.

## Main classes

| Class | Namespace |
| --- | --- |
| `Resource`, `Dashboard`, `Admin` facade (`Sevak88\Admin\Facades\Admin`) | `Sevak88\Admin` |
| Fields, `Tab`, `Section`, `Columns`, `Heading`, `Note`, `Condition`, `FieldContext` | `Sevak88\Admin\Fields` |
| `Action`, `BulkAction`, `ActionResult`, `Duplicate` | `Sevak88\Admin\Actions` |
| `SelectFilter`, `BooleanFilter`, `DateRangeFilter`, `NumberRangeFilter`, `BelongsToFilter`, `Filter` | `Sevak88\Admin\Filters` |
| `Metric`, `Trend`, `Breakdown`, `RecordList`, `Progress`, `Table`, `Note`, `Actions`, `DateRange`, `Period`, `TrendUnit` | `Sevak88\Admin\Widgets` |
| `Export`, `ExportFormat` | `Sevak88\Admin\Exports` |
| `Audit`, `AuditEvent` | `Sevak88\Admin\Audit` |
| `Reorder` | `Sevak88\Admin\Ordering` |
| `GlobalSearch` | `Sevak88\Admin\Search` |
| `RecordAction` enum: `View`, `Create`, `Update`, `Delete`, `Restore`, `ForceDelete` | `Sevak88\Admin` |
| `AdminUser`, `AdminRole` | `Sevak88\Admin\Models` |
| `Roles` | `Sevak88\Admin\Roles` |
| `ContentLocales` | `Sevak88\Admin\Support` |

`Sevak88\Admin\Fields\Note` and `Sevak88\Admin\Widgets\Note` share a name, and `Date`, `DateTime` and `File` clash with PHP's `DateTime` and Laravel's `File`, so import them with an alias when both are needed.
