# Changelog

## 1.1.0

### Added

- An `Address` field: the address people read, with real places suggested as they type. `coordinates('latitude', 'longitude')` also saves the chosen place's point and shows a map where people click or drag the marker, and `parts()` saves its street, city, postcode, country and other parts in columns of their own. `countries()` limits the suggestions, and `autocomplete(false)` makes a plain input. See [Addresses and maps](https://admin.webtop.us/docs/fields/maps.html).
- A `Location` field: a point picked on a map, typed as two numbers, or found with `search()`. It is stored in two decimal columns with `longitude()`, or in one JSON column with `json()`.
- Map providers in `config/admin.php` under `maps`. `osm`, the default, needs no key: Leaflet draws OpenStreetMap, and Photon suggests places. Nominatim is a setting away, with a Search button as its usage policy asks. `google` uses Google Maps and the Places API (New) once `ADMIN_GOOGLE_MAPS_KEY` is set. Fields choose one with `provider()`, and `ADMIN_MAP_PROVIDER` sets the default.
- Searches go through your server, which keeps server keys out of the browser, remembers OpenStreetMap answers for a day, and lets only admins who may change the field search. The map loads in its own file, `admin-maps.js`, only on pages that show one.
- `window.Admin.map(name, component)` registers a map driver of your own, such as Mapbox, for a provider's `map` option.
- `admin:doctor` checks the providers of every address and location field: an unknown provider, a missing Google key, or a tile address without `{z}`.

### Upgrading

Run `php artisan admin:install`, or `php artisan vendor:publish --tag=admin-assets --force`, to publish the new `admin-maps.js`. A published `config/admin.php` needs no change: the `maps` settings come from the package until you add them.

## 1.0.0

### Changed

- The package is now `webtop-us/admin`, with the namespace `WebtopUs\Admin`, from `github.com/webtop-us/admin`. `sevak88/admin` is abandoned on Packagist and gets no more releases. Nothing else changed: the config, routes, tables, views, language files and the `/admin` address stay the same.
- The old `Sevak88\Admin` class names keep working through aliases. The first time your code uses one, every class of the package is aliased at once, so old names in type declarations, such as a policy's `Sevak88\Admin\Models\AdminUser $user`, work too. That raises one deprecation notice, which Laravel writes to its deprecations log channel, and costs about 10 ms per request until your code uses the new names. The aliases are removed in 2.0.
- The AI agent skill is now `webtop-us-admin`. `php artisan admin:ai` replaces the old `sevak88-admin` folder and the old section in `AGENTS.md`, `CLAUDE.md` or `GEMINI.md`.
- `admin:doctor` lists your files that still name `Sevak88\Admin` classes.

### Upgrading from sevak88/admin

1. In your `composer.json`, replace `"sevak88/admin": "^0.43"` with `"webtop-us/admin": "^1.0"`, then run `composer update sevak88/admin webtop-us/admin`.
2. Run `php artisan admin:install`. It refreshes the assets and the AI agent files and runs a new migration, which renames the package's classes in `admin_audit_logs`, so the history of admin users and roles stays visible. Deployments that skip it run `php artisan migrate --force`.
3. Replace `Sevak88\Admin` with `WebtopUs\Admin` in your code. On Linux: `grep -rlE 'Sevak88\\{1,2}Admin' app config routes database tests resources/views | xargs sed -i -E 's/Sevak88(\\{1,2})Admin/WebtopUs\1Admin/g'`. On macOS, use `sed -i '' -E`. Rename them all at once: a file that names an old class only in a type declaration fails once no other file uses an old name. Then `php artisan admin:doctor` shows what is left.
4. With Laravel Boost, run `php artisan boost:update` and delete the old `sevak88-admin` skill folders it leaves behind.

Plugins that require `sevak88/admin` keep installing, because `webtop-us/admin` replaces it.

## 0.43.0

### Added

- The system information panel links a newer release of the admin to its changes: What's new, next to the release, opens it in the [changelog](https://admin.webtop.us/docs/reference/changelog.html) on the documentation site, in a new tab. `GET system-info/updates` adds `notes_url` to the package's rows for it. A published `topbar` part shows it too, because it draws the admin's own `AppSystemInfo`.

## 0.42.0

### Added

- A Backups screen for the backups that `spatie/laravel-backup` makes. Install that package with `composer require spatie/laravel-backup` and set `ADMIN_BACKUPS=true`. The screen lists the backups on every disk in its `config/backup.php`, newest first, and downloads or deletes one. Back up now starts a backup of the database and files, the database only, or the files only, on the queue, one at a time, and the screen shows it running and says when it is done or has failed. Set `ADMIN_BACKUPS_CONNECTION` and `ADMIN_BACKUPS_QUEUE` to choose the queue. There is no restore.
- While roles are off, every admin may use it, unless you define the `viewAdminBackups`, `createAdminBackups` and `deleteAdminBackups` gates. While roles are on, the View backups, Create backups and Delete backups permissions decide.
- `admin:doctor` reports backups turned on without the package, backup disks the app does not define, and backups on the sync queue. `admin:inspect` shows whether backups are on.

## 0.41.1

### Changed

- The AI agent skill covers nested records: it is used for menus and category trees, shows the migration a nested table needs, and explains choosing a parent with a `BelongsTo` to the same resource. Run `php artisan boost:update`, or `php artisan admin:ai` without Boost, to update the copy in your project.

## 0.41.0

### Added

- Nested records. `Reorder::make('position')->nested('parent_id')` lets records hold other records, such as menu items or categories, with an order per parent. The list shows a tree whose rows open and close, and each browser remembers them. A dragged row takes the level of where it lands, shown as you drag, and dragging sideways nests it under the row above or moves it out. The arrow keys on its handle work too. Nested rows have Move to top level in their menu. `maxDepth(3)` limits the levels. A `BelongsTo` to the resource itself picks the parent on forms. A record can never go under itself or something under it.
- Deleting a nested record keeps its children: they move up into its place, even when the parent key's foreign key cascades. A restored record goes last under its parent, or at the top level when its parent is gone.
- `POST resources/{resource}/move` moves one nested record, and the list request takes `tree=1`.

## 0.40.0

### Added

- A system information button in the top bar, showing the environment, the Laravel, PHP and package versions, the drivers in use and the server's limits, with a warning when debug mode is on in production. It also shows newer releases of Laravel and this package, from Packagist, which `ADMIN_SYSTEM_INFO_UPDATES=false` turns off. Every admin sees it while roles are off, and only super admins while they are on. Set `ADMIN_SYSTEM_INFO=false` to turn it off. If you published the `topbar` part, publish it again or add `<AppSystemInfo />` from `window.Admin`. Its sections open and close, and each browser remembers them.
- The system information panel lists known vulnerabilities in the app's Composer packages, like `composer audit`, with their severity, CVE and advisory, and a badge with their count. Opening the panel sends Packagist the names of the packages installed from there, at most twice a day, and never those of private packages.

### Changed

- The package requires `composer/semver`, to compare installed versions with the affected ones.

## 0.39.0

### Added

- Screens of your own. A resource's `views()` replaces its `index`, `create`, `show`, `edit` or `history` screen with a Vue component, such as `orders/Show.vue`, or a Blade view, such as `admin.orders.show`. A view can hold anything, the screen's permission still applies, and a Vue view can draw the admin's own screen in its slot.
- `php artisan admin:view orders/Show.vue` or `admin:view admin.orders.show` creates a starter view, and registers Vue views in an existing `resources/admin/index.js`.
- `window.Admin` has `view()`, `request()`, which calls the admin's API, `notify()` and `useRouter()`.
- `admin:doctor` finds missing views and entry files that do not register them, and `admin:inspect` lists each resource's views.
- Cloudflare Turnstile on the login, registration, forgot password and reset password pages. Set `ADMIN_TURNSTILE_SITE_KEY` and `ADMIN_TURNSTILE_SECRET_KEY` to turn it on, and `turnstile.pages` to choose the pages. If you published one of these pages, add `<x-admin::auth.turnstile page="login" />` above its button first. `admin:doctor` checks this.

### Fixed

- A sidebar group declared `collapsed()` opens when it holds the current page. It stayed closed until an admin opened it once.

## 0.38.0

### Added

- Sidebar groups. A resource joins a group by returning its key from `group()`, and `Admin::navigationGroups()` with `NavigationGroup::make('sales')->label(fn () => __('Sales'))->icon('shopping-bag')` names, draws and orders the groups. `collapsed()` starts a group closed. Admins open and close groups, each browser remembers them, and the group holding the current page always opens. In the sidebar collapsed to icons, a group is its icon, and clicking it opens a menu of its screens beside the sidebar.
- `navigationOrder()` on resources sorts the sidebar within a group, or among the screens outside every group.
- Create and edit forms show a skeleton shaped like the form, with its tabs, fields and footer, while the record loads, instead of a line of text.

### Changed

- `GET resources` lists resources in sidebar order: outside every group first, then each group. Without groups, the order is unchanged. Each resource definition has a `group` key, and `window.AdminConfig` has `navigationGroups`.
- A published `sidebar` part keeps working: it gets the same flat `items`, now sorted by group, each with an optional `group`. Publish it again to draw the groups.

## 0.37.1

### Changed

- The AI agent skill now covers custom field types in full: every PHP hook, such as `exportValue()`, `auditValue()` and `afterDelete()`, and every prop of the Vue component. It lists the whole public `window.Admin` API, including `relationOptionPage()`, `uploadFile()` and `generateSlug()`, which it used to call internal. It also describes every config key, adds a page of known limits, and links each topic to its page on the documentation site.
- The skill's roles section lists every permission name and when it is offered, shows how to seed roles in code, and describes the rules against escalation and losing the last super admin.
- `AppExport` and `AppGlobalSearch` are documented as part of `window.Admin`, which published `index-header` and `topbar` parts already relied on.

### Fixed

- The AI agent skill listed only some of the field types that refuse `translatable()`. It now names the nine that accept it. It also said `Trend` takes `link()`, which it does not, and left `DateRange` and `MorphTo` out of the fields a repeater refuses. It said a super role grants everything, without saying that policies still apply to super admins.

- `admin:doctor` no longer suggests `admin:resource --force` for a model without a policy, which would overwrite the resource. It says which policy file and methods to add.

## 0.37.0

### Added

- Guidelines and a skill for AI coding agents, in `resources/boost`. Projects using Laravel Boost get them with `php artisan boost:update`.
- `php artisan admin:ai` writes them for other agents: a marked section in `AGENTS.md`, `CLAUDE.md` or `GEMINI.md`, and the `webtop-us-admin` skill in the agent's skills folder, for Claude Code, Codex, Copilot, Cursor, Gemini CLI, Junie, Kiro and other `AGENTS.md` agents. Running it again replaces only that section and that folder.
- `admin:install` offers it on projects without Boost, and refreshes the files on later runs. `--without-ai` skips both.
- `php artisan admin:inspect` describes the registered resources, or one in full, with their fields, rules, columns, filters, actions, features and policy, and the dashboard and config. `--json` prints every detail.
- `php artisan admin:doctor` checks the admin's set-up and explains each problem: unpublished or outdated assets, pending migrations, no admin or a gate that refuses them, roles with no super admin, missing policies and policy methods, resources that fail to build, sorted or searched columns the table lacks, missing relationships, outdated published copies, an outdated custom build and outdated AI agent files. It exits with an error code on errors, or on warnings too with `--strict`, so it can run in CI.

## 0.36.0

### Upgrading

- The admin's default address is now `/admin` instead of `/admin-app`. Apps that set `ADMIN_PATH`, or publish `config/admin.php` with a `path` of their own, are not affected. To keep the old address, set `ADMIN_PATH=admin-app` in `.env`. Otherwise, update bookmarks and links, and check that the app has no route of its own under `/admin`.

## 0.35.0

### Added

- The admin has a tab icon, an Apple touch icon and app icons drawn from the package logo, and a web app manifest at `{path}/manifest.webmanifest`, so browsers can install it. Run `php artisan vendor:publish --tag=admin-assets --force` after updating to publish the icons.
- `ADMIN_FAVICON` (`admin.brand.favicon`) replaces those icons with your own.

## 0.34.0

### Changed

- Dragging a row below the last row, or above the first, and dropping it there moves the record to the next or previous page. A bar shows which page while dragging, and the row stays inside the table instead of disappearing.
- Moving a record to the next or previous page opens that page, with the record's handle focused.

### Removed

- Page Up and Page Down on a drag handle no longer move the record to another page. Use the row's menu, or drop the row past the table's edge.

### Fixed

- The arrow keys did nothing after clicking a drag handle, because the click left the handle without focus.
- The arrow keys did nothing after dragging a row, because the row lost focus when it moved.

## 0.33.0

### Added

- Records can move to the next or previous page of an ordered list, from the row's menu or with Page Up and Page Down on the drag handle. The record becomes the first row of the next page or the last of the previous one.

### Changed

- The reorder route takes one key more than the largest page size.

## 0.32.0

### Changed

- `icon()` on resources, actions, bulk actions and widgets takes any Lucide icon name, such as `eye-off`, instead of about 60. Names the admin does not bundle are drawn from the full icon set, which loads the first time one is shown.
- `icon()` on actions, bulk actions, widgets and `Actions::link()` throws `InvalidArgumentException` for a name that is not a Lucide icon, instead of showing a grid. Check your icon names when upgrading.

### Added

- The demo's categories have Show in shop and Hide from shop bulk actions.

## 0.31.0

### Added

- Records can be put in order by dragging them on the list, with `Resource::reorder()` returning `Reorder::make('position')`. The list then shows that order by default, as do relationship options and global search, and new records go last. Handles work with a mouse, touch or the arrow keys, while the list is not sorted, searched or filtered. Moves need the update ability and are kept in the history.
- `AuditEvent::Reordered`, recorded by default for resources with `audit()`.

## 0.30.0

### Added

- Action forms can ask for related records with `BelongsTo` and `BelongsToMany`, such as the category to move products to. The handler gets the chosen model, or an Eloquent collection, loaded through the related resource's `query()` and `scopeOptions()`. `fillUsing()` takes models or keys. Their options load through new routes that repeat every check of running the action.
- `window.Admin.relationOptionPage()`, which loads a relationship field's options from `meta.options_path` when an action form sets it. Fields published before this release still search the resource's own options route, so republish `BelongsToField` and `BelongsToManyField` to use them in action forms.

## 0.29.0

### Added

- `Markdown`: text with a toolbar and a preview, stored as typed and shown formatted.
- `Code`: code or other text in a monospace editor with line numbers. `json()` accepts only valid JSON.
- `Icon`: an icon picked from Lucide, stored by its name. The icons are a new file, `admin-icons.js`, which loads only where an icon field shows.
- `DateRange`: a first and a last date in two columns, chosen in one calendar.
- `Field::writtenAttributes()`, for fields that write more than one attribute. Two fields of a resource writing one attribute are refused.

## 0.28.0

### Added

- Actions and bulk actions can ask for values in a dialog before they run, with `fields()`. The handler gets the checked values as its last argument. `fillUsing()` sets what the dialog starts with, and `auditData()` keeps the answers in the history. Actions without `fields()` are unchanged.

## 0.27.0

### Added

- `Country`, `Locale` and `Timezone`: selects with built-in lists, narrowed and ordered with `only()`, `except()`, `first()` and `add()`. Country and language names follow the admin's language when PHP has the `intl` extension, and are English without it. `Country::all()` and its siblings give the same list to a filter.
- `Year`: a dropdown of years, newest first.
- `Month`: a month and year, stored as text such as `2026-11` or as its first day with a date cast.
- `Rating`: stars.
- `Slider`: a number chosen on a range.
- `BelongsToMany::pivotFields()`: edit columns of the pivot row, such as a quantity, with each chosen record. The field's API value is then a list of `{id, pivot}` rows. Fields without it are unchanged.
- `MorphOne`: the one related record through a polymorphic relationship.
- `HasManyThrough` and `HasOneThrough`: read-only records related through another model.
- `BelongsToMany` is tested and documented with `morphToMany()` and `morphedByMany()` relationships.
- Form layout: `Section` groups fields under a title, with `description()`, `collapsible()` and `collapsed()`, `Columns` puts fields side by side, and `Heading` and `Note` add text between them. All take `showWhen()`, `hideWhen()` and `showWhenFilled()`, work inside and outside tabs, and sections show on the detail page.

### Fixed

- A record that a `BelongsTo` or `BelongsToMany` field already holds no longer blocks saving the form after it left the field's `scopeOptions()`. New choices outside the scope are still refused, and fields with `dependsOn()` still accept only what they offer.

### Changed

- `Select::exportValue()` may return a number, for fields that extend it.

## 0.26.0

### Added

- `Tags`: free-text tags in a JSON column, with suggestions, a limit and rules for each tag.
- `KeyValue`: names and values people add themselves, stored as one JSON object. Numbers, booleans and nested values written by other code keep their type unless they are edited.
- `Computed`: a value from a closure, shown on lists and detail pages and exported, with `with()` to eager load what it reads.
- `Hidden`: a value the form sends without showing an input.
- `Phone`: a checked phone number, shown as a link that calls it.
- `prefix()` and `suffix()` on `Text` and `Number`, such as `#` or ` kg`. A published `TextField` or `NumberField` does not show them until it is published again.

## 0.25.4

### Changed

- The admin has a logo of its own, shown in the sidebar and above the login forms in place of the first letter of the application's name. It uses your brand colour. `ADMIN_LOGO` and `ADMIN_LOGO_DARK` replace it as before. A sidebar or logo view published before this version keeps the letter until it is published again.
- The README shows screenshots, which link to the documentation.

## 0.25.3

### Changed

- The README and the Packagist page link to the documentation at https://admin.webtop.us, with screenshots of every screen.

## 0.25.2

### Changed

- The package is published on Packagist as `webtop-us/admin`, from the public repository `github.com/webtop-us/admin`: install it with `composer require webtop-us/admin`.
- Tagged archives, which Composer installs, no longer include `ai-docs/` and `docs/`.

### Added

- `examples/ember-roasters` in the repository: a demo coffee shop with categories, tags, products with a recycle bin, customers, four months of orders and a dashboard, with list filters, record and bulk actions, exports, history, duplicating, a translatable tagline, a dependent shipping field, banners that pick images from a shared file library, a star rating field of its own, a dashboard slot and a complete German translation of the admin, ready to copy into a fresh Laravel app.

## 0.25.1

### Fixed

- `php artisan wayfinder:generate`, which Laravel's starter kits run from Vite, no longer fails in apps with the admin installed.
- The account page's cards have no outer border, like resource forms.
- The light theme's page background is a little darker, so cards stand out more.

## 0.25.0

### Added

- Fields can show only while another field has a certain value, with `showWhen()`, `hideWhen()` and `showWhenFilled()`, or a `Condition` combining several tests. The form shows and hides them as you type. A hidden field is not validated or saved, and keeps its stored value unless it has `clearWhenHidden()`. Lists and detail pages leave out values that do not apply to a record.
- Fields can change with other fields' values through `dependsOn()`: narrow a select's options, change help text, rules or read-only, or narrow a `BelongsTo` or `BelongsToMany` field's records with `scopeOptions()`, such as cities by country. The form asks the server after each change, and saving runs the same callback, so only offered values are accepted.

## 0.24.0

### Upgrading

- Log in as is off by default. Set `ADMIN_IMPERSONATION=true` to offer it, with roles on. A published `config/admin.php` from an older version needs no change, because the package's defaults fill in the new setting.

### Added

- Super admins can log in as another admin, from each admin's row menu and page on the Admin users screen, while roles and `impersonation.enabled` are on. A bar at the top shows whose account is open, with Return to my account. Nobody can log in as themselves, or as a third admin while logged in as someone else. Logging out ends both logins, and returning logs out instead when the super admin was deleted or changed their password meanwhile.
- The history records who logged in as whom, and notes the super admin's name on every change made meanwhile.

### Fixed

- Confirmations of row actions on list pages wrap their text and align left, instead of running on one line.

## 0.23.0

### Upgrading

- A host that published the `form-footer` part keeps the old Save options menu on phones until it publishes the part again.

### Added

- `window.Admin.AppPopoverLayer`, which places a plugin's own dropdown panel like the core ones: next to its control on larger screens, and kept on the screen on phones.

### Changed

- On phones, every dropdown, menu and date picker opens below its control, or above it near the bottom of the screen, and moves sideways when needed, so none of them runs off the edge. This fixes the content language dropdown on multilingual forms.
- Open dropdowns, menus and the global search window have no border, only a shadow. In the dark theme, open dropdowns are a step lighter than the cards under them.
- The list's controls, the record page's buttons, and the search box, dropdown and buttons of relationship sections have no border.
- Form tabs sit on a tinted rail under a Sections label.

## 0.22.1

### Fixed

- The message of an opened log entry can be selected and copied.
- Sortable column titles on lists show a pointer cursor.

## 0.22.0

### Upgrading

- New config group `logs`, off by default. Hosts with a published `config/admin.php` get the defaults without changes. Turn the screen on with `ADMIN_LOGS=true`.
- While roles are on, admins need the new View log files and Delete log files permissions, or a super role, to use the Logs screen.
- A host with its own `user_model` must define the `viewAdminLogs` and `deleteAdminLogs` gates before turning logs on, because the defaults only accept `AdminUser`.
- A host that published the `topbar` part keeps the full language selector on phones until it publishes the part again.

### Added

- A Logs screen, with `logs.enabled`: the log files in `storage/logs`, read newest first like a console, grouped by day, with each entry's level, time and message, and its full text and stack trace a click away. Admins can download or delete a file. Access follows the `viewAdminLogs` and `deleteAdminLogs` gates, and the View log files and Delete log files permissions while roles are on.

### Changed

- On phones, the top bar's language selector shows only a globe, and the search button is a larger icon button that matches the theme button.

### Fixed

- Pagination buttons on lists and related records show a pointer cursor.

## 0.21.0

### Changed

- Editing a translated value from the list has language buttons, so every language can be changed in the same editor. A language with an error is marked, and the editor switches to it.

### Fixed

- Select boxes, including the language selector in the top bar, and the content language buttons show a pointer cursor.
- Switching a Boolean column in the list shows a saved message, like the other editable columns.
- Errors from list rows, record pages and related records show with the alert icon instead of the success check.

## 0.20.0

### Upgrading

- A host that published the `detail-header` part keeps its old row of buttons until it publishes the part again. Its History link keeps working.
- The sidebar is now dark navy in both themes and shows the dark theme logo, `brand.logo_dark`, falling back to `brand.logo`. A host with a single logo drawn for light backgrounds should add a version that reads on navy as `ADMIN_LOGO_DARK`.
- Hosts that override `--admin-*` colours should check them against the new palette.
- A host that published the `topbar` part or a dashboard widget keeps its border until it publishes it again or removes `border border-line` from its copy.
- New colour and shadow variables: `--admin-chart-1` to `--admin-chart-8`, `--admin-line-soft`, `--admin-control-shadow`, `--admin-card-shadow` and `--admin-overlay-shadow`. Hosts that override `--admin-line` or `--admin-shadow` for a theme should set these too.

### Changed

- A new palette: a deep navy sidebar in both themes, cool neutrals and a clearer azure accent in the light theme, and a navy dark theme.
- A record's page has Edit as its one main button. The first two custom actions stay beside it, and the other actions, History, Duplicate and Delete move into a menu, with Delete set apart at the end.
- Action menus set destructive items apart with a divider when they end the menu.
- Clearer type on the system fonts: page titles are larger, labels above record sections and table headers are small capitals in a muted colour, headings balance their lines, and text renders smoother on macOS.
- Depth follows one system: buttons and inputs have a faint shadow, content cards a barely visible one, and menus, dropdowns and dialogs a stronger one, so they clearly float above the page. Dashboard widgets match the other cards. Rows inside tables and record sections use a quieter divider, most visible in the dark theme.
- On phones, a list row shows only its menu, which gains View, Edit and Delete, so titles have room. The search box shares its row with icon-only Filters and Recycle bin buttons, and a record's page keeps its custom actions in the menu beside Edit.

- The sidebar, topbar, list table, list filters, record form, record page sections, related records, history and dashboard cards have no border. They stand off the page by colour and shadow. In the dark theme the sidebar uses the topbar's colour.

### Fixed

- The list's actions column fits its buttons, with no empty space before the first one.
- The View and "…" buttons on list rows show a hover background. They used the row's own hover colour, so nothing changed.
- Dashboard cards with a range no longer cut their label short, such as "Ne…" for New articles. Narrow cards put the range under the label.

### Added

- `admin.brand.color` and `admin.brand.color_dark`, or `ADMIN_BRAND_COLOR` and `ADMIN_BRAND_COLOR_DARK`, set the accent from a hex colour, adjusted just enough to keep text readable in each theme.
- Eight chart colours, `--admin-chart-1` to `--admin-chart-8`, for chart series and breakdown segments without a colour of their own. The first follows the accent.
- `AppActions` takes `trigger="button"` for a bordered menu button that matches the buttons beside it.

## 0.19.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets. Nothing else is needed.
- A host that published the `topbar` part keeps its full-width bar inside the new floating frame until it publishes it again or removes `sticky`, the bottom border and its margins from its copy.
- Hosts that override `--admin-*` colours for the dark theme or the sidebar should check them against the new values.

### Changed

- The sidebar and top bar float as rounded panels with a soft shadow and a small gap around them. The top bar stays in view while scrolling.
- The sidebar is white in the light theme and follows the theme, so each brand logo only needs to read on its own theme.
- The dark theme is a lighter slate rather than near black, with a slightly brighter accent so every text colour keeps 4.5:1 contrast.
- The search dialog has a blurred backdrop, a short entrance animation, resource icons on each result, highlighted matches, an Esc button and a footer listing the keys.

### Added

- Tooltips with an arrow name each icon of the collapsed desktop sidebar, on hover and keyboard focus.

## 0.18.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets. Nothing changes until a host uses the new options.
- A published `config/admin.php` keeps working. Copy `roles.dashboard_permission` from the package's file to change it there, or use `ADMIN_DASHBOARD_PERMISSION`.
- A published `sidebar` part needs no change, because it receives its items from the layout, which leaves the dashboard out when the admin may not open it.

### Added

- `Admin::permission()` declares a permission of the host's own, listed below the Roles screen's grid. `Roles::permits()` checks it, and allows it while roles are off.
- `permission()` on every widget shows it to roles holding that permission, in place of view permission on the resource it reads. Its data still comes through the resource's query.
- `roles.dashboard_permission`, off by default with `ADMIN_DASHBOARD_PERMISSION`. While roles are on, the dashboard then needs View the dashboard. Admins without it do not see it in the sidebar, and land on their first resource.

## 0.17.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and run the new migration, which adds the `admin_roles` and `admin_role_user` tables. Deployments that skip it run `php artisan migrate --force`. Nothing changes until roles are turned on.
- A published `config/admin.php` keeps working. Copy the `users` and `roles` sections from the package's file to change them there, or use the `.env` keys.
- To turn roles on, run `php artisan admin:roles`, which gives every current admin the new Super admin role, then set `ADMIN_ROLES=true`. A host that swaps `user_model` must implement `WebtopUs\Admin\Roles\HoldsAdminRoles` with the `HasAdminRoles` trait on it first.
- A host calling `Gate` directly for a resource ability should call `$resource->permits()` instead, so roles apply.
- A host that published the `sidebar` part gets no collapse button until it publishes it again or adds the `collapsed` prop to its copy.

### Added

- Roles and permissions, off by default with `ADMIN_ROLES`. A role grants View, Create, Edit and Delete per resource, Restore and Delete permanently for resources with soft deletes, and Manage the file library, or everything as a super admin role. Admins can have several roles. Policies still apply on top, and a model without a policy is allowed by its role alone. A Roles screen with a permission grid appears while it is on, together with the Admin users screen, and admins cannot give more than they hold or remove the last super admin. `php artisan admin:roles` prepares an existing app, `admin:make-user --super` gives the role, and `admin:install` offers roles on a new install.
- An Admin users screen, off by default with `ADMIN_USERS`, for creating, editing and deleting admins from the admin, with or without roles. Without roles, every admin may use it unless the host defines a policy for the user model or the `manageAdminUsers` gate.
- `Resource::permits()` and `authorizeAbility()`, the one access check for any policy ability, used everywhere the admin checked `Gate` before.
- A button at the left of the top bar collapses the sidebar to icons on screens from the `md` breakpoint up, and expands it again. The choice is remembered per browser. The phone drawer is unchanged.

## 0.16.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets. A host that published the `topbar` part shows the user and Log out in both places until it removes them from its copy. A published `sidebar` part keeps working without the user block.

### Changed

- The user's name, which opens the account page, and Log out moved from the top bar to the bottom of the sidebar. A published topbar keeps working, because it still receives the user props, but then shows them in both places until it is published again or edited.
- The light and dark switcher is a bordered button, the same height as the search box and language selector beside it, in the top bar and on the login pages.
- The search box is centred in the top bar, and wider on large screens.

## 0.15.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- An Empty recycle bin button in the recycle bin, which permanently deletes every deleted record the admin may delete, with their files.

## 0.14.0

### Upgrading

- Run `composer update webtop-us/admin`, which installs `bacon/bacon-qr-code`, then `php artisan admin:install` to refresh the assets and run the new migration, which adds the `two_factor_*` columns to `admin_users`. Deployments that skip it run `php artisan migrate --force`.
- A published `config/admin.php` keeps working. Add the `two_factor` section from the package's file to change its settings there, or use the `.env` keys.
- A host that swaps `user_model` needs the `two_factor_*` columns on its own table before turning two-factor authentication on.

### Added

- Two-factor authentication. Turn it on with `ADMIN_TWO_FACTOR=true`, and choose `ADMIN_TWO_FACTOR_METHOD=authenticator`, for Google Authenticator and similar apps, or `email`. Admins turn it on from their account page with a QR code or an emailed code, and get eight one-time recovery codes. Login then asks for a code after the password. Admins keep their method when the config changes. `php artisan admin:reset-two-factor {email}` turns it off for someone who is locked out.

### Changed

- The Recycle bin button is hidden inside the bin, where the bar's Back button leaves it.

## 0.13.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- Models using `SoftDeletes` get the recycle bin at once. Restoring and deleting permanently need `restore()` and `forceDelete()` in their policies, so without them the buttons stay hidden. Return false from a resource's `softDeletes()` to keep the bin off.
- Records in the JSON API now carry `trashed`, `deleted_at`, `abilities.restore` and `abilities.force_delete`.

### Added

- Soft deletes. Lists of models using Laravel's `SoftDeletes` trait hide deleted records and get a Recycle bin button that lists them. From the bin, or a deleted record's page, admins can restore a record or delete it permanently, checked by the policy's `restore` and `forceDelete` abilities. Deleted records can be read and their history opened, but not edited. Both events are recorded in the audit log.

## 0.12.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- A published `topbar` part keeps working, but shows no search until you publish it again.

### Added

- Global search. Return `GlobalSearch::make()` from a resource's `globalSearch()` method, and the top bar gets a search box, also opened with Ctrl+K or Cmd+K, that searches every such resource at once with its list's own search. Results are grouped by resource, with an optional subtitle, a limit per resource and a See all link to the list.

## 0.11.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- `MorphMany` relationship field, the other side of `MorphTo`, such as an article's comments. It shows the same list as `HasMany`, with search, pages, attach and detach, and its Create button starts the related form with the type and the parent chosen.
- `MorphTo` relationship field. List the resources a record can belong to with `types()`, and the form asks for the type, then searches the records of that type. Lists and the detail page show the type and the title. Laravel's morph map aliases work.
- `HasOne` relationship field. It shows the one related record, such as a user's profile, in its own section on the detail page, with View and Edit links, or a Create button that starts the related form with the parent chosen. Relationships with `latestOfMany()` or `ofMany()` work too.

## 0.10.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and run the new `admin_audit_logs` migration. Deployments that skip it run `php artisan migrate --force`.
- A published `index-header` part keeps working, but shows no Export button until you publish it again. A published `detail-header` part shows no Duplicate button until you publish it again, and duplicating from the row menu still works.

### Added

- List exports. Return `Export::make()` from a resource's `export()` method, and the list gets an Export button that downloads CSV or Excel. Choose the columns, the formats, the file name and who may export. People pick the format and either the rows on the page or every record matching the search and filters, in the list's order. Exports of all matching records stop at `admin.export.max_rows`, 10,000 by default. Excel needs PHP's `zip` and `xmlwriter` extensions, and no new Composer package.
- Fields can set how they are exported with `exportValue()`, and refuse it with `isExportable()`.
- Audit log. Return `Audit::make()` from a resource's `audit()` method to record who created, edited, deleted or ran an action on each record through the admin, with each value before and after, and show it on a History page, opened from a button on the record's page. Passwords, secrets and fields hidden from the page are only noted as changed. Leave attributes out with `except()`, choose events with `events()`, limit readers with `canView()`, and turn off IP addresses with `withoutIpAddress()`. Prune old entries with `admin.audit.keep_days` and `php artisan model:prune --model="WebtopUs\Admin\Models\AdminAuditLog"`.
- Duplicate records. Return `Duplicate::make()` from a resource's `duplicate()` method, and records get a Duplicate button on their page and in the row menu. It opens the create form filled with the record's values, so nothing is saved until the admin saves. Leave attributes out with `except()`, change the values with `using()`, or replace the form with your own copying code with `handle()`, which can ask first with `confirm()`. Uploaded files, passwords, secrets and related lists are never copied, and unique slugs get a free one. Fields can change their copied value with `duplicateValue()`, or refuse with `isDuplicable()`.

## 0.9.7

### Upgrading

- Run `composer update webtop-us/admin`. No assets changed.

### Added

- `php artisan admin:field StarRating` creates a new field type: a PHP class next to your resources and a starter Vue component in `resources/admin/fields`, built and loaded like a published field. It refuses built-in field names and never overwrites files without `--force`.

## 0.9.6

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- A published `topbar` part keeps working, but the user's name does not link to the account page until you publish it again. Open it at `/admin-app/account` meanwhile.
- A published `views/partials/guest/brand` or `sidebar` part keeps working but ignores the new logo settings. Publish it again, or delete it, to use them.

### Added

- An account page, opened from the user's name in the top bar, where admins change their name and email, change their password, log out their other browsers and delete their own account. A new email and every other change need the current password, a new email is verified again while verification is on, and the only account cannot be deleted. Turn it off with `account.enabled` or `ADMIN_ACCOUNT`, and deletion alone with `account.deletion` or `ADMIN_ACCOUNT_DELETION`.
- A changed password now logs the admin out in other browsers on their next request. Only the admin login ends, never the host application's.
- Logo images from `admin.brand.logo` and `admin.brand.logo_dark`, or `ADMIN_LOGO` and `ADMIN_LOGO_DARK`, as a full URL or a path in `public/`. The auth pages and the sidebar show the one for the current theme, and switch with it. One logo alone is used for both. Without either, the first letter of the app name stays the mark.

## 0.9.5

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Fixed

- Spinners, such as the one on the Save button, were drawn up and to the left on forms with a SunEditor field, because SunEditor's stylesheet replaced the page's `spin` animation. Its animation is now renamed when it loads.

## 0.9.4

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and language files.

### Added

- While a form saves, its fields are locked and dimmed under a Saving message, and the Save button shows a spinner. A published `form-footer` part keeps its own button. Adds the `loader` icon.

## 0.9.3

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and language files.
- A `form-footer` part published before this release keeps working and saves with the remembered option, but has no menu. Publish it again to get the menu.

### Added

- The Save button on create and edit forms has a menu with Save and back to list, Save and view, and Save and keep editing. Picking one saves at once, and the browser remembers it for every form, so the Save button shows that choice next time. The `form-footer` part gets an `afterSave` prop and a `save-with` event.
- `check`, `chevron-down` and `list` icons.

### Changed

- Save and back to list, the default, opens the list when the form was not opened from it, such as from a record's page. Cancel still returns to the page that opened the form.

## 0.9.2

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- `RichText::fullHtml()` keeps all static HTML, including inline styles, classes, figures, captions, tables and link targets, and still removes scripts, event handlers, `javascript:` links, frames, embedded objects and forms. With `editor('suneditor')`, SunEditor keeps that markup while editing and offers image sizes, alignment and captions.

### Fixed

- SunEditor's image dialog no longer shows the caption checkbox on fields that do not keep captions.

## 0.9.1

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and language files.

### Added

- `RichText::editor()` chooses the editor for a field: `tiptap`, `quill` (Quill 2) or `suneditor` (SunEditor 3). `rich_text.editor` in `config/admin.php`, or `ADMIN_RICH_TEXT_EDITOR`, sets the default, which stays `tiptap`. Each editor is its own file, loaded only by forms that use it, and every editor's HTML is sanitized the same way.
- `window.Admin.editor(name, editor)` registers another editor, as a Vue component or an adapter with `mount()`, for `RichText::editor(name)`. A name nothing registered falls back to TipTap.
- TipTap has an HTML button to view and edit the source.

### Changed

- `window.AdminConfig.editorUrl` is replaced by `editorUrls`, with one URL per built-in editor.

## 0.9.0

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets and language files.

### Added

- `Media` field for one file in a `spatie/laravel-medialibrary` collection, such as a featured image. It uploads, replaces and removes the file, shows a preview from a conversion such as `thumb`, and with `fromUrl()` also downloads a file from a web address. Downloads refuse addresses inside the network, on every redirect, and stop at 20 MB. Spatie is suggested, not required, and the model must implement its `HasMedia`.
- `GET {path}/api/media/{media}`, which serves media library files and conversions through signed admin URLs.
- The upload route takes a `url` for media fields with `fromUrl()`.

## 0.8.5

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Changed

- Laravel 12 is supported as well as Laravel 13. PHP 8.4 or later is still required.
- Checkboxes are drawn in the admin's own style, with a clearer border, a filled accent box with a check mark, and a dash for a partly selected page, in light and dark themes. This covers list row selection, Select fields shown as checkboxes, and the file manager. A published `SelectField` keeps the browser's checkboxes until it is published again.

### Fixed

- Rows selected on one list no longer stay selected on another resource's list when their keys match, such as after selecting every article and opening categories.

### Added

- `AppCheckbox` on `window.Admin`, for plugins and published fields.

## 0.8.4

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- Bulk actions. A resource's `bulkActions()` turns on row checkboxes and a bar of actions for the selected rows. `BulkAction::make()` handlers receive every selected record at once, and `BulkAction::delete()` deletes them, removing their files. Each selected record must allow the action's ability, `update` by default, or nothing runs. Resources have none by default.
- `AppActions` takes `recordIds` to run bulk actions, for screen parts and plugins.

## 0.8.3

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- The list API now only accepts a `per_page` that is one of the resource's page sizes, instead of any number from 1 to 100. If your own code calls it with another size, add that size to `admin.pagination.per_page_options` or the resource's `perPageOptions()`.

### Added

- People can choose how many records a list page shows, from a Per page menu below the list. The choice is kept in the address and remembered per resource in the browser.
- `pagination.per_page` and `pagination.per_page_options` in the config set the default page size and the choices, and `perPageOptions()` sets the choices for one resource, next to `perPage()`.

## 0.8.2

### Upgrading

- Run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Changed

- The record page shows translated fields one language at a time, with the same language buttons as the form, instead of listing every language under each field. It starts with the admin's current language, and an empty translation shows as empty.

## 0.8.1

### Fixed

- Rich text no longer loses text inside wrappers it removes, such as `span`, `font`, `div` or `nobr` from pasted or older HTML. Their text is kept, and `b` and `i` are kept as bold and italics. Before, the sanitizer removed them together with their text, both when showing a value and when saving it.

## 0.8.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.8`, run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- Rich text fields can keep images with `allowImages()`, inserted from the editor by address, and extra attributes with `allowAttributes()`, such as classes on paragraphs or a lazy-loading `data-src` on images. The editor keeps them while editing, and the record page shows lazy images from `data-src`.
- A Minor heading (H4) button in the rich text editor.

## 0.7.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.7`, run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.

### Added

- A `Secret` field for values code reads back, such as API tokens. The value is stored as typed but never sent to the browser: lists and record pages show only whether it is set, an empty input keeps it, and `clearable()` offers a way to remove it.

## 0.6.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.6`, run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- If you published `parts/index-header` or `parts/detail-header`, republish them to show custom actions, or add `AppActions` to your copy.

### Added

- Custom actions, declared in a resource's `actions()` method. Record actions show in a menu on each row and as buttons on the record page, and standalone actions show at the top of the list. An action can ask for confirmation, show only for some records or admins, and answer with a message, an error, a new page or a file download. Link actions open a URL worked out for each record.
- `AppActions` on `window.Admin`, for published parts and plugins.
- Notices can show an error icon.
- Icons: `copy`, `download`, `external-link`, `link`, `play`, `send`, `share` and `upload`.

## 0.5.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.5`, run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- Add a `filters()` method to a resource to give its list filters. Nothing changes for resources without one.

### Added

- List filters, declared in a resource's `filters()` method: options, yes or no, date ranges, number ranges and related records, or any condition with `query()` or a custom filter class. A Filters button opens a panel above the list, active filters show as removable chips, and the values are kept in the URL. Plugins can add filter controls with `window.Admin.filter()`.
- An X button in the list's search box clears the search at once, the same in every browser.
- `AppDatePicker` takes an optional `placeholder`, shown while no date is chosen.

### Changed

- Buttons made with `AppButton` show the pointer cursor on hover.

### Fixed

- `admin.css` is built only from the Vue and Blade sources, so text in the docs, the changelog or the built files can no longer add classes. The CI check that `dist/` matches a fresh build passes again. A few classes nothing in the package used are no longer in `admin.css`, so a published field or part using a class the package does not use needs its own style, as before.

## 0.4.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.4`, run `composer update webtop-us/admin`, then `php artisan admin:install` to refresh the assets.
- If you published `fields/slug` or `fields/select`, republish them, or read the new `recordId` prop before the route, so they behave as on the edit form inside the list editor.

### Added

- List columns can be edited in place with `inlineEditable()`. Clicking the cell opens a small editor that saves only that value, with the same rules and access as the edit form. Yes-or-no columns switch with one click.
- Field components receive an optional `recordId` prop on forms.

### Fixed

- Building the assets no longer reads the built files in `dist/` for class names, so two builds in a row give the same `admin.css`.

## 0.3.0

### Upgrading

- Change the requirement in your `composer.json` to `^0.3`, run `composer update webtop-us/admin`, then `php artisan admin:install`, which publishes the new `admin-charts.js`.
- After login the admin now opens the dashboard. Add `app/Admin/Dashboard.php` to show your own widgets on it.

### Added

- The auth pages are built from small views that can be published one at a time: the logo, the top bar, an empty footer, and the form box, input, button, status message and links as Blade components.
- An empty `partials/head` view on every page, for a favicon or other head tags.
- `admin:publish` without arguments opens a search to pick what to publish, and accepts several items at once.
- The sidebar, top bar, list and record page headers, form heading, form section menu and form footer can be published with `admin:publish parts/...` and replaced, like fields.
- Published fields and parts are found by file name when building, so deleting one and building again restores the package's version. `admin:publish` also shows how to rebuild on every save.
- Named slot points on those screens, filled with `window.Admin.slot()`, for adding things such as a sidebar link without replacing a part.
- `window.Admin.part()`, `slot()`, `icon()`, `AppButton`, `AppSlot`, `LocaleSwitcher` and `RouterLink` for plugins and published parts.
- A dashboard page, which is the admin's home and opens after login. It is a clean page that welcomes the user, and the sidebar links to it. The whole page can be published as `parts/dashboard`, and the `dashboard.actions`, `dashboard.start` and `dashboard.end` slot points add content to it.
- Dashboard widgets, listed in `app/Admin/Dashboard.php`, starting with metric cards: a count, sum, average, minimum or maximum over a resource, or any number from a callback, with ranges the viewer can switch, a change on the previous period, currency and percent formats, icons, colours and links. Widgets can be limited to some users, cached and refreshed.
- Trend charts of a count, sum or average over time, by hour, day, week or month, as a line, area or bars, with the period's total and its change.
- Breakdown charts that split a count or sum by a column, as a donut with a legend or as bars, with labels from a list, an enum or a callback, colours, and the smaller groups added together as Other.
- Charts use Chart.js from a separate `admin-charts.js`, loaded only when a chart shows.
- Record list widgets showing a few of a resource's records in its list columns, with links to each record and the full list.
- Progress widgets showing a value against a target as a bar, table widgets for any rows, note widgets for text with links, and quick action widgets with buttons for creating records or opening pages.
- `window.Admin.AppFieldValue`, which shows a field's value the way the list does.
- `admin:publish widgets/...`, `window.Admin.widget()`, `AppWidgetGrid`, `AppChart` and `formatNumber()`, to change a widget's look or add new widget types.
- `admin:publish --list` shows a description of each item, and whether a published copy is unchanged, customised or changed in the package since it was published. Published files are recorded in `resources/admin/published.json`.

### Changed

- Logging in, and opening the admin's home, shows the dashboard instead of the first resource's list. A link to a page inside the admin still returns there after login.

## 0.2.2

### Added

- Translatable fields through `translatable()`, stored as JSON per language and compatible with `spatie/laravel-translatable`. Languages come from the new `content_locales` setting.
- A language switcher on forms with translatable fields, and every language on the detail page.
- `admin:resource` makes JSON and array-cast columns translatable.
- `File` and `Image` fields, which store uploads on a Laravel disk chosen with `disk()`, in a folder chosen with `directory()`. Files are served through signed admin URLs, so private disks work.
- The `uploads.temporary_directory` config setting.
- `Field::afterSave()` and `Field::afterDelete()` hooks.
- `window.Admin.uploadFile()` for plugins.
- A `FileManager` field, which picks a file from a shared library folder on a Laravel disk. The file manager can browse, search, upload several files with drag and drop, create folders, and move, copy or delete several items at once.
- The `manageAdminFiles` gate for creating folders, moving, copying and deleting library files.
- `window.Admin.AppFileManager`, the file manager dialog, for plugins.
- `lang/en/files.php` for file manager messages.
- Form tabs through `Tab::make()` in `fields()`, shown as headed sections on the detail page.
- `Resource::flatFields()` and `Resource::tabs()`, and a `tab` key in field definitions.
- A sticky form footer, with the number of errors after a failed save.
- A `Password` field, which hashes on save, never sends the hash to the browser, and can generate a password with `withGenerator()`.
- Password reset for admins, with its own `admin_password_reset_tokens` table and the `password_reset` config settings.
- Required marks on form labels, and Vue inputs on the login and registration pages.
- `window.Admin.AppPasswordInput` for plugins.
- A `RichText` field, with a TipTap editor loaded from a separate `admin-editor.js`, and HTML sanitized on save and on read.
- `Email` and `Url` fields, validated by type and shown as links.
- `Select::multiple()`, which stores several choices as a JSON list.
- A `BelongsToMany` field, which syncs a pivot table and only offers records in the related resource's scope.
- A `Slug` field, which follows another field with `from()`, and suggests a free slug with `unique()`.
- `window.Admin.generateSlug()` for plugins.
- A `HasMany` field, which lists related records on the detail page, with a Create button, and optionally attaching and unlinking records.
- A `Repeater` field, which stores a list of items made of sub-fields in one JSON column.
- Radio, checkbox and button displays for `Select`, coloured badges with `badges()`, descriptions, and options from a backed enum with `enum()`.
- A `Price` field, with a currency and decimal places, or integer minor units.
- A `Time` field, with a minute step, limits and optional seconds.
- A `Gallery` field, which stores several uploads in order in one JSON column, with optional alt text.

### Changed

- Form tabs are a vertical section menu beside the form, and a dropdown on phones. The content language control moved into the section header as a compact segmented control, shown only on sections with translated fields.

## 0.2.1

### Changed

- PHP 8.4 or later is required. The test tools, Pest 5, no longer run on PHP 8.3.

## 0.2.0

### Added

- A language selector, with the choices set in the `locales` config.
- A topbar with breadcrumbs, the language selector, the theme switcher and Log out.
- A light and dark theme switcher, on every page.
- Resource icons through `Resource::icon()`.
- Separate list columns through `Resource::columns()`.
- Human guides in `docs/`.
- A view button on list rows.
- Switching actions off per resource through `Resource::deniedActions()`.
- A slide-in navigation drawer on small screens.
- `admin:install` adds a Composer `post-update-cmd` script that republishes the assets, so they always match the installed version.

### Changed

- Settings missing from a published `config/admin.php`, including ones inside groups such as `registration`, now use the package defaults. Before, only top-level settings did.
- A refreshed interface: icons, a pinned actions column, badges for boolean and select values, toggle switches, and a new login page.
- Empty values show a dash.
- Lists use numbered pagination.
- The list's actions column has a fixed width, and a shadow while columns are hidden behind it.
- Date and time fields use a custom calendar picker.
- Form errors appear in a panel that links to each field.
- Lists show skeleton rows while loading.
- Dropdowns use a custom component with search, and relationship dropdowns load more as you scroll.
- Saving or cancelling a form returns to the page that opened it.

## 0.1.0

The first release.

### Added

- Resource classes for Eloquent models, found automatically in `app/Admin`.
- List, detail, create and edit screens, with search, sorting and pagination.
- Fields: `Text`, `Textarea`, `Number`, `Boolean`, `Select`, `Color`, `Date`, `DateTime` and `BelongsTo`.
- A separate `admin` guard, `admin_users` table and login, isolated from the host's users.
- Optional registration and email verification, with registration off by default.
- Field plugins through `Admin::script()`, `Admin::style()` and `window.Admin`.
- Language files for all interface text.
- `admin:install`, `admin:resource`, `admin:publish` and `admin:make-user`.
