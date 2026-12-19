<img src=".github/logo.svg" alt="" width="72" height="72">

# webtop-us/admin

A CRUD admin for Laravel models. Point it at a model and get a searchable list, forms and a detail page, with its own login that stays separate from your application's users.

It needs PHP 8.4 or later and Laravel 12 or 13. Hosts do not need Node.

**Documentation, with screenshots of every screen: [admin.webtop.us](https://admin.webtop.us)**

<a href="https://admin.webtop.us/docs/dashboard/"><picture><source media="(prefers-color-scheme: dark)" srcset="https://admin.webtop.us/docs/assets/screens/home-dashboard-dark.webp"><img src="https://admin.webtop.us/docs/assets/screens/home-dashboard-light.webp" alt="The admin dashboard of a coffee shop, with revenue, orders and charts"></picture></a>

<table>
    <tr>
        <td width="50%" valign="top"><a href="https://admin.webtop.us/docs/crud/screens.html"><picture><source media="(prefers-color-scheme: dark)" srcset="https://admin.webtop.us/docs/assets/screens/screen-list-dark.webp"><img src="https://admin.webtop.us/docs/assets/screens/screen-list-light.webp" alt="A product list with images, status badges and row actions"></picture></a><br><a href="https://admin.webtop.us/docs/crud/screens.html">Lists with search, sorting and inline editing</a></td>
        <td width="50%" valign="top"><a href="https://admin.webtop.us/docs/crud/screens.html"><picture><source media="(prefers-color-scheme: dark)" srcset="https://admin.webtop.us/docs/assets/screens/screen-form-dark.webp"><img src="https://admin.webtop.us/docs/assets/screens/screen-form-light.webp" alt="A product form with sections, choices and tags"></picture></a><br><a href="https://admin.webtop.us/docs/crud/screens.html">Forms with sections and validation</a></td>
    </tr>
    <tr>
        <td width="50%" valign="top"><a href="https://admin.webtop.us/docs/records/filters.html"><picture><source media="(prefers-color-scheme: dark)" srcset="https://admin.webtop.us/docs/assets/screens/filters-panel-dark.webp"><img src="https://admin.webtop.us/docs/assets/screens/filters-panel-light.webp" alt="An order list with its filter panel open"></picture></a><br><a href="https://admin.webtop.us/docs/records/filters.html">Filters</a></td>
        <td width="50%" valign="top"><a href="https://admin.webtop.us/docs/records/bulk-actions.html"><picture><source media="(prefers-color-scheme: dark)" srcset="https://admin.webtop.us/docs/assets/screens/bulk-bar-dark.webp"><img src="https://admin.webtop.us/docs/assets/screens/bulk-bar-light.webp" alt="A product list with several rows selected and a bar of bulk actions"></picture></a><br><a href="https://admin.webtop.us/docs/records/bulk-actions.html">Bulk actions</a></td>
    </tr>
</table>

## Installation

```bash
composer require webtop-us/admin
php artisan admin:install
```

The install command publishes the package's files, runs the migrations and helps you create the first admin. Open `/admin` and log in.

## Adding a model

```bash
php artisan admin:resource Post
```

This reads the model's table and creates `app/Admin/PostResource.php` and a policy. Resources in `app/Admin` are found automatically.

```php
class PostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'max:255'])->sortable()->searchable(),
            Textarea::make('Body'),
            BelongsTo::make('Category')->resource(CategoryResource::class),
        ];
    }
}
```

To give the list its own columns and order, add a `columns()` method that returns fields. Columns are display only.

To switch an action off for everyone, return it from `deniedActions()`, such as `RecordAction::Delete`. It is refused on the server as well as hidden.

The generated policy allows every admin user, so tighten it if admins need different access. A model with no policy is denied.

## Fields

| Kind | Fields |
| --- | --- |
| Text | `Text`, `Textarea`, `RichText`, `Email`, `Url`, `Slug`, `Password` |
| Numbers and choices | `Number`, `Price`, `Boolean`, `Select`, `Color` |
| Dates and times | `Date`, `DateTime`, `Time` |
| Files | `File`, `Image`, `Gallery`, `FileManager` |
| Relationships | `BelongsTo`, `BelongsToMany`, `HasMany` |
| Places | `Address` with suggestions as you type, and `Location`, a point on a map |
| Groups | `Repeater`, and `Tab` to split a form into sections |

The [fields guide](https://admin.webtop.us/docs/fields/) explains when to use each one, with screenshots.

Each field type validates its own values, and only declared fields are ever read or written.

A field can show only while another field has a certain value. The form shows and hides it as people type, and the server checks the same condition when saving, so a hidden field is never validated or written:

```php
Number::make('Discount')->showWhen('on_sale', true)->rules(['required']),
```

A field's choices can also follow another field, such as cities by country. The server narrows them and validates against the same list:

```php
BelongsTo::make('City')->resource(CityResource::class)
    ->dependsOn('country', fn (BelongsTo $field, array $values) => $field
        ->scopeOptions(fn (Builder $query) => $query->where('country_id', $values['country']))),
```

Text fields can hold one value per language. Store them in a JSON column with an `array` cast, or use `spatie/laravel-translatable`, and list the languages in `content_locales`:

```php
Text::make('Title')->translatable()->rules(['required', 'max:255']),
```

The form gets a language switcher, and the first language is the main one: it is required when the field is, and shown wherever a translation is missing. `admin:resource` makes JSON columns translatable for you.

## Dashboard

Admins land on a dashboard after logging in. List widgets in `app/Admin/Dashboard.php` to show your own numbers on it:

```php
class Dashboard extends \WebtopUs\Admin\Dashboard
{
    public function widgets(): array
    {
        return [
            Metric::make('New orders')->count(OrderResource::class)->ranges(DateRange::Last30Days, DateRange::Last7Days),
            Trend::make('Orders per day')->count(OrderResource::class)->ranges(DateRange::Last30Days)->area(),
            Breakdown::make('Orders by status')->count(OrderResource::class)->groupBy('status'),
            RecordList::make('Latest orders')->resource(OrderResource::class),
        ];
    }
}
```

Widgets are metric cards, trend and breakdown charts, record lists, progress bars, tables, notes and quick actions. Widgets over a resource read only the records it shows, and only appear for admins who can list it. Each widget loads its own data, and charts load their drawing code only when the dashboard has one. See [the dashboard guide](https://admin.webtop.us/docs/dashboard/).

## Users and access

The admin has its own guard, `admin_users` table and login page, so your application's users cannot log in to it.

```bash
php artisan admin:make-user
```

Registration with email verification is available, and off by default. New accounts can open the admin, so restrict access with the `viewAdmin` gate and your policies before you enable it:

```env
ADMIN_REGISTRATION=true
ADMIN_EMAIL_VERIFICATION=true
```

An Admin users screen manages admins from the admin itself, and roles limit each admin to chosen resources and abilities, with super admin roles that allow everything. Both are off by default. Before turning roles on in a project that already has admins, run `admin:roles`, which makes every current admin a super admin, so nobody is locked out:

```bash
php artisan admin:roles
```

```env
ADMIN_USERS=true
ADMIN_ROLES=true
```

Roles turn the Admin users screen on too. Model policies still apply on top of roles.

With roles on, super admins can also log in as any other admin from the Admin users screen, and return to their own account from a bar at the top. It is off by default:

```env
ADMIN_IMPERSONATION=true
```

## Customising

Change the URL, middleware and other settings in `config/admin.php`. The prefix can also be set with `ADMIN_PATH`.

Publish only the part you want to change:

```bash
php artisan admin:publish                # search and pick
php artisan admin:publish --list         # list everything, with what you published
php artisan admin:publish views/login
php artisan admin:publish views/partials/guest/brand
php artisan admin:publish lang/ui
php artisan admin:publish fields/text
php artisan admin:publish parts/sidebar
php artisan admin:publish parts/dashboard
php artisan admin:publish widgets/metric
```

Views, language files and config work as soon as you edit them. A published field, screen part or widget needs Node, because it has to be compiled. The command shows you how.

To add a new field or widget type, write a plugin. `examples/color-picker` in the repository is a complete one.

To see the admin with realistic data, copy `examples/ember-roasters`, a small coffee shop with products, customers, orders and a dashboard, into a fresh Laravel app. Its README has the three commands.

## Icons and themes

Set a resource's sidebar icon with `icon()`, using any [Lucide](https://lucide.dev/icons) icon name, such as `file-text` or `users`.

The admin has light and dark themes. It follows the system setting until someone chooses, and the choice is remembered in that browser. Give it your logo, tab icon and accent colour in `.env`:

```env
ADMIN_LOGO=images/logo.svg
ADMIN_FAVICON=images/favicon.svg
ADMIN_BRAND_COLOR=#c2410c
```

Without `ADMIN_FAVICON`, the tab and the installed app use the package's own icon.

For anything more, override the `--admin-*` CSS variables.

## Languages

All text is in language files. To add a language, create `lang/vendor/admin/{locale}/` with translated copies of `ui.php`, `auth.php` and `mail.php`, then list it in `config/admin.php`:

```php
'locales' => [
    'en' => 'English',
    'de' => 'Deutsch',
],
```

A language selector appears when more than one locale is listed. It only changes the admin, not your application. Anything you leave untranslated falls back to English.

These are the admin's interface languages. The languages your records are written in are a separate setting, `content_locales`. See Fields above.

## AI coding agents

The package ships guidelines and a skill that teach AI coding agents how to build with it. With [Laravel Boost](https://github.com/laravel/boost), they are added by `php artisan boost:update`. For other setups, run:

```bash
php artisan admin:ai
```

It asks which agents the project uses, such as Claude Code, Codex, Copilot or Cursor, then adds a section to `AGENTS.md` or `CLAUDE.md` and copies the `webtop-us-admin` skill into the agent's skills folder. Run it again after updating the package. It only replaces what it wrote. See [AI coding agents](https://admin.webtop.us/docs/ai-agents.html).

Two commands let agents, and you, check the admin as the app really has it:

```bash
php artisan admin:inspect posts   # one resource's fields, rules, filters and actions; --json for everything
php artisan admin:doctor          # finds set-up problems and explains each one; exits 1 on errors
```

## Updating

```bash
composer update webtop-us/admin
php artisan admin:install
```

The install command is safe to run again. It refreshes the compiled assets and the AI agent files, adds new migrations and keeps your edited files.

### Moving from sevak88/admin

This package was called `sevak88/admin`, with the namespace `Sevak88\Admin`, until version 0.43, and is `webtop-us/admin` from 1.0. The old name is abandoned and gets no more releases. In `composer.json`, replace `sevak88/admin` with `webtop-us/admin`, run `composer update sevak88/admin webtop-us/admin` and `php artisan admin:install`, then replace `Sevak88\Admin` with `WebtopUs\Admin` in your code. The old class names keep working until then, with deprecation notices, and `php artisan admin:doctor` lists the files that still use them. The [changelog](CHANGELOG.md) has the details.

## Documentation

The [documentation](https://admin.webtop.us/docs/) has a guide for everything in this README and more: installation, a first CRUD, every field, filters, actions, exports, the history, the dashboard, roles, two-factor login, languages, branding, extending the admin and a configuration reference, with screenshots of each screen.

## License

MIT. See [LICENSE](LICENSE).
