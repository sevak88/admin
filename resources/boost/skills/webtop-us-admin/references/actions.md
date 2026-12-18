# Actions and record features

Full guides: [Actions](https://admin.webtop.us/docs/records/actions.html), [Bulk actions](https://admin.webtop.us/docs/records/bulk-actions.html), [Exports](https://admin.webtop.us/docs/records/exports.html), [Duplicating](https://admin.webtop.us/docs/records/duplicating.html), [Reordering](https://admin.webtop.us/docs/records/reordering.html), [History](https://admin.webtop.us/docs/records/history.html), [Soft deletes](https://admin.webtop.us/docs/crud/soft-deletes.html).

Each feature here is off until the resource turns it on. Every one repeats the resource's access checks on the server.

## Custom actions

`actions()` adds buttons that run your code. A record action shows in each row's menu and on the record's page. A standalone action shows at the top of the list.

```php
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\RecordAction;

public function actions(): array
{
    return [
        Action::make('Publish')->icon('send')
            ->visibleWhen(fn (Article $article): bool => ! $article->is_published)
            ->handle(function (Article $article): ActionResult {
                $article->update(['is_published' => true]);

                return ActionResult::message('Published');
            }),
        Action::make('Archive')->icon('archive')->destructive()->confirm('Archive this article?')
            ->handle(function (Article $article): void {
                $article->archive();
            }),
        Action::link('Open on site', fn (Article $article): string => route('articles.show', $article))->newTab(),
        Action::make('Rebuild index', 'rebuild')->standalone()->icon('refresh-cw')
            ->handle(function (): ActionResult {
                RebuildSearchIndex::dispatch();

                return ActionResult::message('Rebuild queued');
            }),
    ];
}
```

| Method | Effect |
| --- | --- |
| `make('Label', 'key')` | The key defaults to the slugged label, and must be unique on the resource |
| `handle(fn (?Model $record))` | The code. Or extend `Action` and override `run()` |
| `link('Label', fn (Model): string)`, `newTab()` | A link worked out per record. URLs must be `/path`, `http` or `https` |
| `standalone()` | Runs with no record, from the list header. Needs `viewAny` |
| `icon('name')` | Any Lucide name. An unknown name throws |
| `confirm('text')`, `destructive()` | Ask first, and show it in red |
| `ability(RecordAction::View)` | The policy ability a record action needs. Default `Update` |
| `visibleWhen(fn (Model): bool)` | Offer it only for some records. Runs per row, so keep it cheap |
| `canRun(fn (AdminUser): bool)` | Offer it only to some admins |

What `handle()` returns:

| Return | Result |
| --- | --- |
| `ActionResult::message('text')` | Shows the message and reloads |
| `ActionResult::error('text')` | Shows an error. Return this for failures people should read, because an exception is a 500 |
| `ActionResult::redirect($url)`, `ActionResult::openUrl($url)` | Goes to a URL, in this tab or a new one |
| A file response, such as `Storage::download()` | Downloads the file |
| `null`, or nothing | Shows a default "done" message and reloads |

Any other return value, such as `true` or a model, throws `LogicException`.

## Bulk actions

`bulkActions()` adds row checkboxes and a bar of actions for the selected rows of one page.

```php
use Illuminate\Database\Eloquent\Collection;
use WebtopUs\Admin\Actions\BulkAction;

public function bulkActions(): array
{
    return [
        BulkAction::make('Publish')->icon('send')->confirm('Publish :count articles?')
            ->handle(function (Collection $articles): ActionResult {
                $articles->each->update(['status' => 'published']);

                return ActionResult::message("Published {$articles->count()} articles");
            }),
        BulkAction::delete(),
    ];
}
```

- Every selected record must allow the ability (`Update` by default, set with `ability()`), or nothing runs.
- `BulkAction::delete()` deletes each record as the delete button does, files included.
- No `visibleWhen()`, `link()` or `standalone()`.

## Action forms

Record, standalone and bulk actions can ask for values first:

```php
Action::make('Refund')
    ->fields([
        Price::make('Amount')->currency('EUR')->rules(['required']),
        Select::make('Reason')->options(['damaged' => 'Damaged', 'other' => 'Other'])->rules(['required']),
        Textarea::make('Note')->showWhen('reason', 'other'),
        BelongsTo::make('Approved by', 'approver')->resource(EmployeeResource::class),
    ])
    ->fillUsing(fn (Order $order): array => ['amount' => $order->total])
    ->auditData()
    ->handle(fn (Order $order, array $data): ActionResult => Refunds::issue($order, $data)),
```

- `handle()` gets the values last: `($record, $data)`, `($records, $data)` for bulk, `($data)` for standalone.
- `$data` holds every declared attribute, validated. `BelongsTo` gives a model, `BelongsToMany` a collection.
- `fillUsing()` sets starting values. `auditData()` stores the answers in the history.
- Not allowed in action forms: uploads, `MorphTo`, `pivotFields()`, repeaters, `KeyValue`, `dependsOn()`, translatable or read-only fields, and tabs.

## Inline editing

```php
Text::make('Title')->rules(['required', 'max:255'])->inlineEditable(),
Select::make('Status')->options([...])->inlineEditable(),
```

- Only on list columns. With `columns()`, mark the column there; the matching field in `fields()` must exist, be writable and support inline editing.
- Runs that one field's rules and needs `update`. Rules comparing fields, such as `after:start_date`, only see the edited value, so leave those fields out.
- Not for `RichText`, `Markdown`, `Code`, `Repeater`, uploads, `FileManager`, `Password`, `Secret`, `Hidden`, `KeyValue`, `Computed`, `BelongsToMany`, or the `HasMany` and `HasOne` families. It throws for them.
- A field that a condition or `dependsOn()` reads cannot be inline editable.

## Exports

```php
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Exports\ExportFormat;

public function export(): ?Export
{
    return Export::make()
        ->columns(['id', 'title', 'status', 'category', Text::make('Created', 'created_at')])
        ->formats(ExportFormat::Csv, ExportFormat::Xlsx)
        ->filename('articles')
        ->maxRows(20000);
}
```

- People export the current page, or all records matching the list's search and filters, in the list's order, through `query()`.
- String columns name fields by attribute. `Password` and `HasMany` cannot be exported.
- XLSX needs the `zip` and `xmlwriter` PHP extensions. Without them only CSV is offered.
- Exports run in the request. Large ones are refused past `maxRows()`, default `admin.export.max_rows`, 10000.

## Duplicating

```php
use WebtopUs\Admin\Actions\Duplicate;

public function duplicate(): ?Duplicate
{
    return Duplicate::make()
        ->except(['views'])
        ->using(fn (array $values, Article $article): array => [...$values, 'status' => 'draft']);
}
```

- By default Duplicate opens a create form filled with the record's values, and nothing is saved until the admin saves it.
- Uploads, `Password`, `Secret` and `HasMany` are not copied. A `unique()` slug gets a free value such as `my-title-2`.
- To copy on the server, with files or relationships, use `handle()`, which must return the new saved record:

```php
return Duplicate::make()->confirm()->handle(function (Article $article): Article {
    $copy = $article->replicate(['views']);
    $copy->slug = "{$article->slug}-copy";
    $copy->save();
    $copy->tags()->sync($article->tags);

    return $copy;
});
```

Needs `create` on the resource and `view` on the record.

## Reordering

```php
use WebtopUs\Admin\Ordering\Reorder;

public function reorder(): ?Reorder
{
    return Reorder::make('sort_order'); // an integer column, `position` by default
}
```

- Drag handles on the list, and Move to next or previous page in the row menu. The manual order becomes the default order everywhere.
- Moving a row needs `update` on every row that changes place.
- New records go last. A unique index on the column breaks it.

### Nested records

```php
// Migration: a nullable key of the same table, next to the order column. Never a unique index on either.
$table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
$table->unsignedInteger('position')->default(0);
```

```php
public function reorder(): ?Reorder
{
    return Reorder::make('position')->nested('parent_id')->maxDepth(3); // parent_id: nullable key of the same table
}

public function fields(): array
{
    return [
        Text::make('Title'),
        BelongsTo::make('Parent')->resource(self::class), // the model needs a parent() BelongsTo on parent_id
    ];
}
```

- The list shows a tree: rows open and close, a dragged row takes the level of where it lands and dragging sideways nests it, and the arrow keys on a handle move it (up and down among siblings, right under the row above, left out). Nested rows have Move to top level in their menu.
- Positions count per parent. Pages count top level records, each followed by everything under it. Searching, sorting and filtering show a flat list without handles.
- `maxDepth()` counts the top level as 1. Without it, 32 levels. Moves, forms and inline edits refuse a parent that is the record itself, something under it, or too deep.
- `admin:inspect --json` shows the parent column as `reorder_parent`.
- Deleting a record moves its children up into its place, so they are kept, even with a foreign key that cascades. A restored record goes last under its parent, or at the top level when the parent is gone.

## History

```php
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Audit\AuditEvent;

public function audit(): ?Audit
{
    return Audit::make()->except(['views'])->events(AuditEvent::Created, AuditEvent::Updated, AuditEvent::Deleted);
}
```

- Records who changed what through the admin, with old and new values, on a History page per record. Changes made by your own code outside the admin are not recorded.
- `Password`, `Secret` and fields hidden from the detail page are recorded as changed, never with values.
- `withoutIpAddress()` stores no IP. `canView(fn (AdminUser $user, Model $record): bool)` limits who reads it.
- To prune old entries, set `audit.keep_days` and schedule `php artisan model:prune --model="WebtopUs\Admin\Models\AdminAuditLog"`.

## Recycle bin

Models using Laravel's `SoftDeletes` get a recycle bin, restore and permanent delete automatically. Restore and permanent delete need the policy's `restore` and `forceDelete` methods. Files stay until a permanent delete. Turn it off with:

```php
public function softDeletes(): bool
{
    return false;
}
```

## Global search

```php
use WebtopUs\Admin\Search\GlobalSearch;

public function globalSearch(): ?GlobalSearch
{
    return GlobalSearch::make()->limit(5)->subtitle(fn (Article $article): string => $article->status);
}
```

Adds the resource to the topbar search (Ctrl+K). It uses the list's searchable fields and `query()`, so it never shows what the list would hide. Eager load what `subtitle()` reads in `query()`.
