# Resources

Full guides: [Generate a resource](https://admin.webtop.us/docs/crud/generate.html), [Shape the resource](https://admin.webtop.us/docs/crud/refine.html), [Lists, pages and forms](https://admin.webtop.us/docs/crud/screens.html), [Who can do what](https://admin.webtop.us/docs/crud/access.html).

A resource is a class in `app/Admin` that extends `WebtopUs\Admin\Resource` and describes one model. Classes there are registered automatically. Subfolders are not scanned, and abstract classes are skipped. Register others in a service provider's `boot()`:

```php
use WebtopUs\Admin\Facades\Admin;

Admin::resources([\App\Billing\Admin\InvoiceResource::class]);
```

## Members

| Member | Required | Purpose | Default |
| --- | --- | --- | --- |
| `static model(): string` | Yes | The model class | |
| `fields(): array` | Yes | Fields, optionally inside `Tab`, `Section` or `Columns` | |
| `title(Model $record): string` | No | Text naming a record in titles, breadcrumbs and relationship dropdowns | The primary key |
| `label(): string` | No | Plural label | From the class name, `ArticleResource` gives `Articles` |
| `singularLabel(): string` | No | Singular label | `Article` |
| `static uriKey(): string` | No | URL key, unique across resources | `articles` |
| `icon(): string` | No | Sidebar icon, any Lucide name such as `file-text` | `layout-grid` |
| `group(): ?string` | No | Key of the sidebar group the resource is listed in, see Sidebar groups below | `null`, outside every group |
| `navigationOrder(): int` | No | Place in the sidebar within its group, lower first | `0`, registration order |
| `views(): array` | No | Your own Vue or Blade file for a whole screen, see [customising.md](customising.md#screens-of-your-own) | `[]` |
| `columns(): ?array` | No | List columns, when they differ from `fields()` | `null` |
| `query(): Builder` | No | Base query for every read and write | All records |
| `searchableAttributes(): array` | No | Columns the list search uses, replacing `searchable()` | The `searchable()` fields |
| `perPage(): int` | No | Default page size | `admin.pagination.per_page`, 25 |
| `perPageOptions(): array` | No | Page sizes offered | `[10, 25, 50, 100]` |
| `deniedActions(): array` | No | `RecordAction` cases switched off for everyone | `[]` |
| `filters(): array` | No | List filters, see [filters.md](filters.md) | `[]` |
| `actions(): array`, `bulkActions(): array` | No | Buttons that run code, see [actions.md](actions.md) | `[]` |
| `export()`, `duplicate()`, `audit()`, `reorder()`, `globalSearch()` | No | Optional features, see [actions.md](actions.md) | `null` |
| `softDeletes(): bool` | No | Recycle bin for models using `SoftDeletes` | `true` when the model uses it |

Never override `flatFields()`, `screenViews()`, `tabs()`, `layout()`, `pageSizes()` or `showsTrashedRecords()`. Package code reads them.

## Example

```php
namespace App\Admin;

use App\Models\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class ArticleResource extends Resource
{
    public static function model(): string
    {
        return Article::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function icon(): string
    {
        return 'newspaper';
    }

    public function query(): Builder
    {
        return parent::query()->where('is_archived', false)->with('category');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'max:255'])->sortable()->searchable(),
            Slug::make('Slug')->from('title')->unique()->rules(['required', 'max:255'])->hideFromIndex(),
            Select::make('Status')->options(['draft' => 'Draft', 'published' => 'Published'])
                ->badges(['draft' => 'gray', 'published' => 'green'])->rules(['required']),
            BelongsTo::make('Category')->resource(CategoryResource::class),
        ];
    }

    public function deniedActions(): array
    {
        return [RecordAction::Delete];
    }
}
```

## List columns

By default the list shows `fields()` visible on the index, in order. Override `columns()` for a different set or order:

```php
public function columns(): array
{
    return [
        Text::make('Title')->sortable()->searchable(),
        Select::make('Status')->options(['draft' => 'Draft', 'published' => 'Published']),
        Text::make('Word Count'),
    ];
}
```

- Columns are display only. Writes come only from `fields()`.
- A column can read a model accessor, such as `getWordCountAttribute()`.
- Sorting needs `sortable()` on the column itself, and a real database column.
- `inlineEditable()` on a column makes its cell editable, see [actions.md](actions.md#inline-editing).

## Scoping with `query()`

`query()` applies to lists, record lookups, updates, deletes, actions, exports, global search and dashboard widgets. Use it for tenant scoping and eager loading:

```php
public function query(): Builder
{
    return parent::query()->where('team_id', request()->user()?->team_id)->with('author');
}
```

Related records follow the related resource's `query()`, so a `BelongsTo` can only choose records that resource shows.

## Sidebar groups

Group resources in the sidebar under headings that open and close. Each resource returns a group key, and the groups are named, drawn and ordered once, in `boot()` of `app/Providers/AdminServiceProvider.php`:

```php
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Navigation\NavigationGroup;

Admin::navigationGroups([
    NavigationGroup::make('shop')->label(fn () => __('Shop'))->icon('store'),
    NavigationGroup::make('content')->label(fn () => __('Content'))->icon('file-text')->collapsed(),
]);
```

```php
// In ProductResource
public function group(): ?string
{
    return 'shop';
}
```

- The key is a lowercase slug, such as `shop` or `order-history`. Resources return the key, never the label.
- Pass the label as a closure, as above, so it follows the admin's language. A plain string also works. Without a label, the key is used, so `order-history` reads Order History.
- `icon()` takes any Lucide name and throws for an unknown one. The default is `folder`.
- `collapsed()` starts the group closed. Admins open and close groups, and each browser remembers them. The group holding the current page always opens.
- A key that is not declared still makes a group, after the declared ones. Declared groups with no resource the admin may list are hidden.
- The sidebar shows the dashboard, then resources outside every group, then the groups in declared order, then Backups and Logs. `navigationOrder()` sorts within each, lower first.
- The built-in Admin users and Roles screens are outside every group. To group them, set `admin.users.resource` or `admin.roles.resource` to your own class extending the built-in one and override `group()`.
- In the collapsed sidebar, a group is its icon, and clicking it opens a menu of its resources.

## Search

The list's search box matches `searchable()` attributes from `fields()` and `columns()` with `LIKE`. Each must be a real column. `searchableAttributes()` lists them in one place, and an empty list hides the box. Never list private columns, because searching can probe them. `BelongsTo` fields cannot be searched or sorted.

## Denying actions and policies

The policy decides per admin and per record. `deniedActions()` switches an action off for everyone, on the server and in the interface:

```php
public function deniedActions(): array
{
    return [RecordAction::Create, RecordAction::Delete];
}
```

Policy methods the admin calls: `viewAny`, `view`, `create`, `update`, `delete`, and `restore` and `forceDelete` for soft deleted models. A missing method refuses.

```php
use WebtopUs\Admin\Models\AdminUser;

class ArticlePolicy
{
    public function update(AdminUser $user, Article $article): bool
    {
        return $article->author_id === $user->getKey() || $user->email === 'editor@example.com';
    }
}
```

Laravel finds policies for models in `App\Models` by name. For other models, register them with `Gate::policy()`.

To hide a resource from everyone, do not register it, or return false from `viewAny`.

## Checking access in your own code

Use the resource, never `Gate` directly, so roles and `deniedActions()` apply:

```php
$resource = app(ArticleResource::class);
$resource->allows(RecordAction::Update, $article);   // bool, for the logged-in admin
$resource->authorize(RecordAction::Update, $article); // throws AuthorizationException
$resource->permits('update', $article, $adminUser);  // any admin, ignores deniedActions()
```
