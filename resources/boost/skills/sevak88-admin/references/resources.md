# Resources

Full guides: [Generate a resource](https://admin.webtop.us/docs/crud/generate.html), [Shape the resource](https://admin.webtop.us/docs/crud/refine.html), [Lists, pages and forms](https://admin.webtop.us/docs/crud/screens.html), [Who can do what](https://admin.webtop.us/docs/crud/access.html).

A resource is a class in `app/Admin` that extends `Sevak88\Admin\Resource` and describes one model. Classes there are registered automatically. Subfolders are not scanned, and abstract classes are skipped. Register others in a service provider's `boot()`:

```php
use Sevak88\Admin\Facades\Admin;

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

Never override `flatFields()`, `tabs()`, `layout()`, `pageSizes()` or `showsTrashedRecords()`. Package code reads them.

## Example

```php
namespace App\Admin;

use App\Models\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Slug;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\RecordAction;
use Sevak88\Admin\Resource;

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
use Sevak88\Admin\Models\AdminUser;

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
