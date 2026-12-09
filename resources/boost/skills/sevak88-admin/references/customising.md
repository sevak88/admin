# Customising

Change behaviour in this order, and stop at the first that works: the resource class, `config/admin.php` or `.env`, a published view or language file, a slot, a published screen part or field. Never edit `vendor/sevak88/admin` or `public/vendor/admin`.

## Config

`config/admin.php` is published by `admin:install`. Read it with `config('admin.*')`, never `env()`. Keys you leave out keep the package defaults.

| Key | Env | Default | Purpose |
| --- | --- | --- | --- |
| `path` | `ADMIN_PATH` | `admin` | URL prefix |
| `domain` | `ADMIN_DOMAIN` | `null` | Serve from its own domain |
| `middleware` | | `['web']` | Runs before the admin's own checks |
| `locales` | | `['en' => 'English']` | Interface languages. A selector appears with more than one |
| `content_locales` | | `['en' => 'English']` | Languages of translatable fields. The first is the main one |
| `resources.path`, `resources.namespace` | | `app/Admin`, `App\Admin` | Where resources are found. `null` path turns discovery off |
| `pagination.per_page` | | `25` | Default page size |
| `rich_text.editor` | `ADMIN_RICH_TEXT_EDITOR` | `tiptap` | `tiptap`, `quill` or `suneditor` |
| `export.max_rows` | | `10000` | Export limit |
| `audit.keep_days` | | `null` | History retention, with `model:prune` |
| `brand.logo`, `brand.logo_dark` | `ADMIN_LOGO`, `ADMIN_LOGO_DARK` | `null` | Logo URL or path in `public/` |
| `brand.favicon` | `ADMIN_FAVICON` | `null` | Tab and app icon |
| `brand.color`, `brand.color_dark` | `ADMIN_BRAND_COLOR`, `ADMIN_BRAND_COLOR_DARK` | `null` | Accent colour, such as `#c2410c` |

Access settings are in [access.md](access.md).

## Commands

| Command | Use |
| --- | --- |
| `admin:install` | First setup, and after each update. Safe to run again: keeps your edited files |
| `admin:resource {Model}` | Generate a resource and policy. `--model=`, `--without-policy`, `--force` |
| `admin:field {Name}` | Generate a field type |
| `admin:publish {items?*}` | Copy package files to customise. `--list` shows everything with what you changed |
| `admin:make-user` | Create an admin. `--super` for the super role |
| `admin:roles` | Give current admins the super role before turning roles on |
| `admin:reset-two-factor {email}` | Turn off two-factor login for one admin |

No command overwrites your files without `--force`.

## Publishing and the shared build

```bash
php artisan admin:publish --list
php artisan admin:publish views/login views/partials/guest/brand   # Blade: works at once
php artisan admin:publish lang/ui                                  # language file: works at once
php artisan admin:publish fields/text parts/sidebar widgets/metric # Vue: needs a build
```

- Views go to `resources/views/vendor/admin`, language files to `lang/vendor/admin/en`, Vue components to `resources/admin/{fields,parts,widgets}`.
- A published copy replaces the package's version everywhere and stops receiving updates. `admin:publish --list` marks copies the package has since changed.
- Vue files compile into one shared build that the admin loads by itself when `resources/admin/dist/custom.js` exists:

```bash
npm install --save-dev vite @vitejs/plugin-vue vue
npx vite build --config resources/admin/vite.config.js
```

- Commit `resources/admin/dist`, or build it on deploy. Commit `resources/admin/published.json` too.
- Components can only use Tailwind classes already in the admin's CSS. Add a `<style>` block for anything new.
- `resources/admin/index.js` registers every `fields/*Field.vue`, `parts/*Part.vue` and `widgets/*Widget.vue` by file name. Add your own `window.Admin.slot()` and `window.Admin.filter()` calls below its comment.

## Custom field types

```bash
php artisan admin:field StarRating
npx vite build --config resources/admin/vite.config.js
```

This writes `app/Admin/Fields/StarRating.php` and `resources/admin/fields/StarRatingField.vue`. Use it as `StarRating::make('Score')`. Until the build runs, the field shows as a text input.

The PHP class extends `Sevak88\Admin\Fields\Field`:

| Method | Purpose |
| --- | --- |
| `component()` | Required. The registered component name, `star-rating` |
| `typeRules()` | Rules every value must pass |
| `meta()` | Settings the component reads as `field.meta` |
| `resolve(Model)`, `fill(Model, $value)` | Read and write the value, when it is not one column as is |
| `supportsTranslations()`, `supportsRepeating()`, `supportsInlineEditing()` | Return false when the field cannot work translatable, in a repeater, or in a list cell |

The Vue component gets `field`, `mode` (`index`, `detail` or `form`), `modelValue`, and in form mode `inputId`, `describedBy` and `invalid`, which must go on the input. It emits `update:modelValue`. Import Vue as usual: the build maps it to the admin's copy. Use `window.Admin.inputClasses` so it matches the core inputs.

Changing a core field instead: `admin:publish fields/text`. `RichText`, `Repeater`, `HasMany`, `HasOne`, `Tags`, `KeyValue`, `Markdown`, `Icon`, `DateRange`, `Media`, `Hidden` and the pivot form of `BelongsToMany` cannot be published.

## Screen parts and slots

Replace a part with `admin:publish parts/{name}`: `sidebar`, `topbar`, `dashboard`, `index-header`, `detail-header`, `form-header`, `form-tabs`, `form-footer`. Parts only draw: keep their props and events, and keep the `<AppSlot>` tags they contain.

To add something without copying a part, register a component at a slot point in `resources/admin/index.js`:

```js
import ReportsLink from './ReportsLink.vue';

window.Admin.slot('sidebar.after-nav', ReportsLink);
```

| Slot point | Where | Props |
| --- | --- | --- |
| `sidebar.before-nav`, `sidebar.after-nav`, `sidebar.footer` | Around the resource menu | None |
| `topbar.start`, `topbar.end` | After the breadcrumbs, before the language switcher | None |
| `dashboard.actions`, `dashboard.start`, `dashboard.end` | Dashboard | None |
| `index.actions`, `index.before-table` | List page | `resource` |
| `detail.actions`, `detail.after-fields` | Record page | `resource`, `record` |
| `form.header`, `form.footer` | Create and edit forms | `resource`, `recordId` |

`window.Admin` also offers `Vue`, `t()`, `icon()`, `AppButton`, `AppSelect`, `AppCheckbox`, `AppDatePicker`, `AppChart`, `AppFieldValue`, `useRoute()`, `RouterLink`, `field()`, `filter()`, `widget()`, `part()`, `editor()` and `formatNumber()`. Anything else in the admin's JavaScript is internal.

## Plugins in their own package

A field, filter or widget shipped as a package registers a prebuilt script instead of using the shared build:

```php
use Sevak88\Admin\Facades\Admin;

Admin::script('color-picker', __DIR__.'/../dist/color-picker.js');
Admin::style('color-picker', __DIR__.'/../dist/color-picker.css');
```

Build it as an IIFE with `vue` external and mapped to the global `Admin.Vue`, because two copies of Vue break the admin. The script calls `window.Admin.field('color-picker', Component)`.

## Languages

All interface text is in language files. To add a language, create `lang/vendor/admin/{locale}/` with translated copies of `ui.php`, `auth.php`, `mail.php` and `files.php` (start from `admin:publish lang/ui` and the others), then list the locale in `locales`. Missing keys fall back to English. Labels in your resources are your own text: wrap them in `__()` for a multilingual admin.

## Branding

Logo, favicon and accent colour come from `.env`, see Config above. For more, override the `--admin-*` CSS variables: a stylesheet registered with `Admin::style()` loads on the admin's screens, and publishing `views/partials/head` adds tags to every page, the login pages included.
