# Customising

Full guides: [Configuration](https://admin.webtop.us/docs/reference/configuration.html), [Commands](https://admin.webtop.us/docs/reference/commands.html), [Publishing](https://admin.webtop.us/docs/extend/publishing.html), [Your own field types](https://admin.webtop.us/docs/extend/custom-fields.html), [Screens of your own](https://admin.webtop.us/docs/extend/screens.html), [Screen parts and slots](https://admin.webtop.us/docs/extend/parts-and-slots.html), [Languages](https://admin.webtop.us/docs/panel/languages.html), [Branding](https://admin.webtop.us/docs/panel/branding.html).

Change behaviour in this order, and stop at the first that works: the resource class, `config/admin.php` or `.env`, a published view or language file, a slot, a published screen part or field, a screen of your own. Never edit `vendor/webtop-us/admin` or `public/vendor/admin`.

## Config

`config/admin.php` is published by `admin:install`. Read it with `config('admin.*')`, never `env()`. Keys you leave out keep the package defaults.

| Key | Env | Default | Purpose |
| --- | --- | --- | --- |
| `path` | `ADMIN_PATH` | `admin` | URL prefix |
| `domain` | `ADMIN_DOMAIN` | `null` | Serve from its own domain |
| `middleware` | | `['web']` | Runs before the admin's own checks |
| `guard` | | `admin` | The admin's auth guard, registered by the package. A guard of that name in `config/auth.php` is used as it stands |
| `user_model` | | `AdminUser` | The model that logs in. Changing it needs your own gates, see [access.md](access.md#using-your-own-user-model) |
| `locales` | | `['en' => 'English']` | Interface languages. A selector appears with more than one |
| `content_locales` | | `['en' => 'English']` | Languages of translatable fields. The first is the main one |
| `resources.path`, `resources.namespace` | | `app/Admin`, `App\Admin` | Where resources are found. `null` path turns discovery off |
| `pagination.per_page` | | `25` | Default page size |
| `pagination.per_page_options` | | `[10, 25, 50, 100]` | Page sizes offered, unless a resource's `perPageOptions()` says otherwise |
| `uploads.temporary_directory` | | `admin-tmp` | Where uploads wait, on the field's own disk, until the form is saved. Uploads never saved stay there, and nothing removes them: schedule a job deleting files older than a day |
| `rich_text.editor` | `ADMIN_RICH_TEXT_EDITOR` | `tiptap` | `tiptap`, `quill` or `suneditor` |
| `maps.provider` | `ADMIN_MAP_PROVIDER` | `osm` | The provider of `Address` and `Location` fields without `provider()`, a key of `maps.providers` |
| `maps.center`, `maps.zoom` | | `[20, 0]`, `2` | Where an empty map starts, unless a field calls `center()` and `zoom()` |
| `maps.providers.osm.map`, `maps.providers.osm.tiles`, `maps.providers.osm.attribution`, `maps.providers.osm.max_zoom` | `ADMIN_MAP_TILES` | `leaflet`, OpenStreetMap's tiles | The map Leaflet draws. Another tile server, such as MapTiler's, needs its own URL with `{z}/{x}/{y}` and its attribution |
| `maps.providers.osm.geocoder`, `maps.providers.osm.url` | | `photon`, `null` | `photon` suggests as you type. `nominatim` searches with a button instead, as its usage policy asks. `url` points either at your own server |
| `maps.providers.google.map`, `maps.providers.google.geocoder` | | `google` | Google Maps and the Places API (New) |
| `maps.providers.google.key` | `ADMIN_GOOGLE_MAPS_KEY` | `null` | Server key for the Places API (New). Never sent to the browser |
| `maps.providers.google.browser_key`, `maps.providers.google.map_id` | `ADMIN_GOOGLE_MAPS_BROWSER_KEY`, `ADMIN_GOOGLE_MAPS_MAP_ID` | the server key, `null` | Key for the Maps JavaScript API, restricted to the admin's address, and a map ID for Google's advanced markers |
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
| `admin:view {path}` | Create a screen of your own: `orders/Show.vue` for Vue, `admin.orders.show` for Blade |
| `admin:publish {items?*}` | Copy package files to customise. `--list` shows everything with what you changed |
| `admin:make-user` | Create an admin. `--super` for the super role |
| `admin:roles` | Give current admins the super role before turning roles on |
| `admin:reset-two-factor {email}` | Turn off two-factor login for one admin |
| `admin:inspect {resource?}` | Describe the resources, or one in full: fields, rules, columns, filters, actions, features and policy. `--json` for every detail |
| `admin:doctor` | Check the set-up and explain each problem. Exits 1 on errors, `--strict` also on warnings, so it can run in CI |
| `admin:ai` | Write the agent guidelines and this skill for agents Laravel Boost does not set up. `--agent=claude` and so on picks agents |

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
- `resources/admin/index.js` registers every `fields/*Field.vue`, `parts/*Part.vue` and `widgets/*Widget.vue` by file name, and every file in `views/` by its path. Add your own `window.Admin.slot()` and `window.Admin.filter()` calls below its comment.

## Custom field types

```bash
php artisan admin:field StarRating
npx vite build --config resources/admin/vite.config.js
```

This writes `app/Admin/Fields/StarRating.php` and `resources/admin/fields/StarRatingField.vue`. Use it as `StarRating::make('Score')`. Until the build runs, the field shows as a text input.

### The PHP class

It extends `WebtopUs\Admin\Fields\Field`. Override only what the field needs, and keep each method's visibility and signature:

| Method | Purpose | Default |
| --- | --- | --- |
| `public component(): string` | Required. The registered component name, `star-rating` | |
| `public meta(): array` | Settings the component reads as `field.meta`. Pass text through `__()` here, because components cannot read your language files | `[]` |
| `protected typeRules(): array` | Rules every value must pass, whatever the resource adds | `[]` |
| `public resolve(Model $record): mixed` | The value sent to the browser | The attribute |
| `public fill(Model $record, mixed $value): void` | Writes the value with `setAttribute()`. Override to transform it or write several attributes | The attribute |
| `public writtenAttributes(): array` | Every attribute `fill()` writes, when it writes more than its own, so no other field may write them | The attribute |
| `public resolveLabel(Model $record): string\|array\|null` | Text shown instead of the value, such as an option's label | `null` |
| `public exportValue(Model $record): string\|int\|float\|bool\|null` | The cell an export writes | The `resolveLabel()` text, or the value, with lists as JSON |
| `public isExportable(): bool` | Return false for secrets or fields with no value of their own | `true` |
| `public auditValue(Model $record): mixed` | The value the history compares and stores | `resolve()` |
| `public masksAuditValue(): bool` | Return true to record only that it changed, never the values | `false` |
| `public isAuditable(): bool` | Return false when the field has no value of its own | `true` |
| `public duplicateValue(Model $record): mixed` | The value a duplicate's create form starts with | `resolve()` |
| `public isDuplicable(): bool` | Return false when the value belongs to one record, such as a stored file | `true` |
| `public afterSave(Model $record): void` | Runs after a create or update is saved. `$record->getPrevious()` holds the old values | Nothing |
| `public afterDelete(Model $record): void` | Runs after a record is deleted, such as to remove files | Nothing |
| `protected supportsTranslations(): bool` | Return false when `resolve()` or `fill()` transforms values, so `translatable()` throws | `true` |
| `protected supportsRepeating(): bool` | Return false when it needs a saved record or its own route, so repeaters, `pivotFields()` and action forms refuse it | `true` |
| `public supportsInlineEditing(): bool` | Return false when its editor does not fit a list cell | `true` |
| `public relationship(): ?string` | A relationship to eager load on lists | `null` |

- In `afterDelete()`, return early while `WebtopUs\Admin\Support\Trash::isRestorable($record)` is true. The record was only soft deleted, and restoring it must bring its files and rows back.
- `meta()` with `'hidden_input' => true` draws no label or input, and still sends the value.
- A field that stores a list can read the column with the protected `storedList($value)`, which accepts an array cast, a collection cast or JSON text.
- Conditions and `dependsOn()` work on your field with no code of its own. When `dependsOn()` runs, the form replaces the field's definition, `meta` included, so a component that caches anything built from `meta` should watch `field`.

### The Vue component

It handles all three modes. Props:

| Prop | When | Meaning |
| --- | --- | --- |
| `field` | Always | The definition: `label`, `attribute`, `readonly` and your `meta` |
| `mode` | Always | `index`, `detail` or `form` |
| `modelValue` | Always | The current value |
| `displayValue` | Optional | Text from `resolveLabel()`, or a map of key to text for fields holding several keys |
| `inputId` | Form | Must be the input's `id`, so the label works |
| `describedBy` | Form | Must be the input's `aria-describedby` |
| `invalid` | Form | True when the field has an error |
| `formValues` | Form, optional | Every value on the form. Read it, never change it |
| `locale` | Form, optional | The content language being edited, for a translatable field |
| `errors` | Form, optional | Errors below the field's own input, keyed by the rest of the path, such as `0.question` |
| `recordId` | Form, optional | The route key of the record being edited, or `null` when creating. Pass it to `uploadFile()` and `generateSlug()` |

Emit `update:modelValue` with the new value, and only the field's own value. Disable the input while `field.readonly` is true: the server ignores read-only values anyway. Import Vue as usual: the build maps it to the admin's copy. Use `window.Admin.inputClasses` so it matches the core inputs.

### Changing a core field

`admin:publish fields/text` copies a core field to edit. `RichText`, `Repeater`, `HasMany`, `HasOne`, `Tags`, `KeyValue`, `Markdown`, `Icon`, `DateRange`, `Address`, `Location`, `Media`, `Hidden` and the pivot form of `BelongsToMany` cannot be published.

## Screens of your own

A resource's `views()` replaces whole screens, keyed `index`, `create`, `show`, `edit` or `history`. Any other key throws. Screens left out stay as they are.

```php
public function views(): array
{
    return [
        'index' => 'admin.orders.index',   // Blade: resources/views/admin/orders/index.blade.php
        'create' => 'orders/Welcome.vue',  // Vue: resources/admin/views/orders/Welcome.vue
        'show' => 'orders/Show.vue',
    ];
}
```

```bash
php artisan admin:view orders/Show.vue      # Vue: then build resources/admin
php artisan admin:view admin.orders.index   # Blade: works at once
```

A view can hold anything, such as a welcome page on the create screen. The screen's own permission still applies.

**Vue** views may declare the props `resource`, `record`, `recordId` and `screen`. Declare only those you use. `record` has `id`, `title`, `fields`, `labels` and `abilities`, and is `null` on `index` and `create`. Emit `reload` to load it again, which also redraws the admin's screen in the slot, so never emit it over a form with unsaved input. `<slot />` draws the admin's own screen, so a view can add to it:

```vue
<script setup>
const props = defineProps({ resource: Object, record: Object });
const emit = defineEmits(['reload']);
const { AppButton, notify, request } = window.Admin;

async function markPaid() {
    try {
        await request(`/resources/${props.resource.uri_key}/records/${props.record.id}/fields/paid`, {
            method: 'PATCH',
            body: JSON.stringify({ paid: true }),
        });
        notify('Marked as paid');
        emit('reload');
    } catch (error) {
        notify(error.message, 'error');
    }
}
</script>

<template>
    <div>
        <AppButton @click="markPaid">Mark as paid</AppButton>
        <slot />
    </div>
</template>
```

This `PATCH` saves one field, which must be an `inlineEditable()` list column. `PUT` on the record saves the whole form.

**Blade** views get `$resource`, `$record` (the model, or `null`) and `$screen`. Add other data with a view composer. They are drawn inside the admin's layout, so write only the content, with no `<html>` or `@extends`.

- `request()` sees the page's query. For paging use `$orders->withPath('')`, so links point at the page and not at the API.
- Link to admin pages with `route('admin.app', 'resources/orders/create')`. They open without a reload.
- Scripts run each time the view is drawn, but a module file runs once per page load, and `DOMContentLoaded` has passed. Listen for `admin:view` on `document`, whose `detail` has `element`, `resource`, `screen` and `recordId`.
- Send forms with `fetch`. A normal form post works, but `$errors` and `old()` are empty when the admin shows the view again.
- The whole model is available, so print only what the admin may see.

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

## The `window.Admin` API

Everything a field, part, widget, filter or slot component may use is on `window.Admin`. Its names are never renamed or removed. `AdminConfig`, the admin's API module and every other component are internal, so never import from the package's JavaScript.

| Member | Purpose |
| --- | --- |
| `Vue` | The admin's copy of Vue. Plugins must use it, because two copies break reactivity |
| `t(key, replacements)` | Text from the admin's `ui.php`. Your own text comes through `meta()` |
| `icon(name)` | The component for any Lucide icon name |
| `inputClasses` | The core inputs' classes, so yours match |
| `formatNumber(value, options)` | A number in the admin's language, with `format` (`number`, `currency` or `percent`), `currency`, `decimals`, `prefix` and `suffix` |
| `useRoute()`, `RouterLink` | The current admin route, such as `params.resource`, and links to admin pages |
| `field(name, component)` | Registers a field component. A core name replaces that field |
| `filter(name, component)` | Registers a list filter control. A core name, such as `select`, replaces it |
| `widget(name, component)` | Registers a dashboard widget component. A core name, such as `metric`, replaces it |
| `editor(name, editor)` | Registers a rich text editor that `RichText::editor(name)` can choose |
| `map(name, component)` | Registers a map driver that a provider's `map` option can name. The component takes `marker`, `center` and `zoom` as `{lat, lng}` and a number, `editable`, `options` (the provider's browser options) and `label`, and emits `update:marker` with `{lat, lng}` |
| `part(name, component)` | Replaces a screen part |
| `slot(name, component)`, `AppSlot` | Adds a component to a slot point, and renders one: `<AppSlot name="sidebar.after-nav" />` |
| `view(path, component)` | Registers a component that `views()` can name. The shared build does it for `resources/admin/views` |
| `request(path, init?)` | Calls the admin's JSON API, such as `/resources/orders/records/5`, with the session and CSRF token. Returns the JSON, and rejects with `message`, `status` and `errors` |
| `notify(message, tone?)` | Shows the admin's notice. `tone` is `success` or `error` |
| `useRouter()` | The admin's router: `useRouter().push({ name: 'records.show', params: { resource, id } })` |
| `fieldOptionPage(uriKey, attribute, search, page, params?)` | One page of a relationship field's options, as `{ options, hasMore }`. `params` takes `type` for `MorphTo`, or `depends` for a field with `dependsOn()` |
| `relationOptionPage(field, uriKey, search, page, params?)` | As `fieldOptionPage()`, but follows `field.meta.options_path` when an action's form sets it. A relationship field must use this one, or it fails in action forms |
| `fieldOptions(uriKey, attribute, search)` | The first page of options |
| `filterOptionPage(uriKey, filter, search, page)` | One page of a relationship filter's options, as `{ options, hasMore }` |
| `uploadFile(uriKey, attribute, file, recordId)` | Uploads a file for a file field, giving `{ token, name, size }`. Rejects with `errors.file` holding validation messages |
| `generateSlug(uriKey, attribute, text, recordId)` | A slug for a `Slug` field, free of other records when the field is unique |
| `AppButton` | The admin's button: `to`, `variant` (`primary`, `secondary` or `danger`), `type`, `disabled`, `borderless` |
| `AppSelect` | The admin's dropdown: `modelValue`, `options` as `{ value, label }`, `multiple`, `remote`, `loading`, `hasMore`, `clearable`, `inputId`, `describedBy`, `invalid` |
| `AppCheckbox` | The admin's checkbox: `modelValue`, `indeterminate`, `disabled` |
| `AppDatePicker` | The date picker: `modelValue` as `Y-m-d`, or `Y-m-dTH:i` with `withTime`, and `inputId`, `describedBy`, `invalid`. Emits `null` when cleared |
| `AppPasswordInput` | The password input with show and generate buttons. `generatorLength` shows the generator |
| `AppFileManager` | The file library dialog for a `FileManager` field: `open`, `uriKey`, `attribute`. Emits `pick` with `{ path, name, url }`, and `close` |
| `AppPopoverLayer` | Where a dropdown panel opens, so it stays on screen on phones |
| `AppActions` | A resource's action buttons: `:actions="record.actions" :uri-key :record-id`, and `layout="menu"`. Emits `done` |
| `AppFieldValue` | A field's value drawn as the list draws it: `:field :value` |
| `AppChart` | A Chart.js chart, loaded on first use |
| `AppWidgetGrid` | Lays out dashboard widgets and loads their data |
| `AppExport` | The list's Export button, as the `index-header` part uses it |
| `AppGlobalSearch` | The topbar's search box and Ctrl+K dialog, as the `topbar` part uses it |
| `AppSystemInfo` | The topbar's system information button, as the `topbar` part uses it. Draws nothing for admins who may not open it |
| `LocaleSwitcher` | The interface language dropdown |

## Plugins in their own package

A field, filter or widget shipped as a package registers a prebuilt script instead of using the shared build:

```php
use WebtopUs\Admin\Facades\Admin;

Admin::script('color-picker', __DIR__.'/../dist/color-picker.js');
Admin::style('color-picker', __DIR__.'/../dist/color-picker.css');
```

Build it as an IIFE with `vue` external and mapped to the global `Admin.Vue`, because two copies of Vue break the admin. The script calls `window.Admin.field('color-picker', Component)`.

## Languages

All interface text is in language files. To add a language, create `lang/vendor/admin/{locale}/` with translated copies of `ui.php`, `auth.php`, `mail.php` and `files.php` (start from `admin:publish lang/ui` and the others), then list the locale in `locales`. Missing keys fall back to English. Labels in your resources are your own text: wrap them in `__()` for a multilingual admin.

## Branding

Logo, favicon and accent colour come from `.env`, see Config above. For more, override the `--admin-*` CSS variables: a stylesheet registered with `Admin::style()` loads on the admin's screens, and publishing `views/partials/head` adds tags to every page, the login pages included.
