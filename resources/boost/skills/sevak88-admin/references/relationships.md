# Relationships

Full guides: [Relationships](https://admin.webtop.us/docs/fields/relationships.html).

For every relationship field, the attribute is the name of the relationship method on the model, and `resource()` names the related resource, which must be registered. Related records are always read through the related resource's `query()`, so its scoping limits what can be chosen and shown.

| Field | Model method returns | Where it shows | Writes |
| --- | --- | --- | --- |
| `BelongsTo` | `BelongsTo` | List, detail, form: a searchable dropdown | The foreign key |
| `BelongsToMany` | `BelongsToMany`, `MorphToMany` or `MorphedByMany` | List as badges, detail, form: a multiple dropdown | Pivot rows, with `sync()` |
| `MorphTo` | `MorphTo` | List, detail, form: a type dropdown and a record dropdown | The type and key columns |
| `HasMany` | `HasMany` | Detail page only: a list of related records | Nothing, except `attachable()` and `detachable()` |
| `MorphMany` | `MorphMany` | As `HasMany` | As `HasMany` |
| `HasOne` | `HasOne`, also with `latestOfMany()` or `ofMany()` | Detail page only: the related record's fields in a section | Nothing |
| `MorphOne` | `MorphOne` | As `HasOne` | Nothing |
| `HasManyThrough` | `HasManyThrough` | Detail page only, read only | Nothing |
| `HasOneThrough` | `HasOneThrough` | Detail page only, read only | Nothing |

## `BelongsTo`

```php
BelongsTo::make('Category')->resource(CategoryResource::class)->rules(['required']),
BelongsTo::make('Author', 'writer')->resource(AdminAuthorResource::class), // calls writer()
```

- Submitted keys are checked against the related resource's `query()`. Do not add an `exists` rule: it would bypass that scoping.
- It cannot be sorted or searched on the list.
- The dropdown searches the related resource's `searchable()` fields, and shows its `title()`. Define `title()` on the related resource, or the dropdown shows ids.
- Narrow the choices with `scopeOptions()`, or by another field's value with `dependsOn()`:

```php
BelongsTo::make('Manager')->resource(EmployeeResource::class)
    ->scopeOptions(fn (Builder $query) => $query->where('is_manager', true)),
```

A `BelongsTo` can point at its own resource, to pick a parent: `BelongsTo::make('Parent')->resource(self::class)`. On a resource with `Reorder::make()->nested()`, it places the record last under the new parent, and refuses a parent that is the record itself, something under it, or too deep. See [actions.md](actions.md#nested-records).

`admin:resource` skips `_id` columns and prints the `BelongsTo` fields to add.

## `BelongsToMany`

```php
BelongsToMany::make('Tags')->resource(TagResource::class)->rules(['max:10']),

BelongsToMany::make('Products')->resource(ProductResource::class)->pivotFields([
    Number::make('Quantity')->min(1)->default(1)->rules(['required']),
    Select::make('Role')->options(['lead' => 'Lead', 'helper' => 'Helper']),
]),
```

- Rules apply to the whole list: `required` needs one, `max:10` allows ten.
- Saving never detaches records the admin cannot see through the related `query()`.
- `pivotFields()` edits pivot columns per row. The relationship needs no `withPivot()`. Pivot fields cannot be relationships, uploads, conditional, dependent, translatable or read only. A custom pivot class's casts apply.
- The same record cannot be attached twice, and pivot rows have no order.

## `MorphTo`

```php
MorphTo::make('Commentable')->types([ArticleResource::class, VideoResource::class]),
```

The model needs `commentable()` returning `morphTo()`, with `commentable_type` and `commentable_id` columns. Morph map aliases work. It cannot be sorted, searched or filtered by the related record, and its options cannot be scoped.

## `HasMany` and `MorphMany`

```php
HasMany::make('Posts')->resource(PostResource::class)->perPage(10)->attachable()->detachable(),
MorphMany::make('Comments')->resource(CommentResource::class),
```

- A searchable list on the parent's detail page, newest first, with the related resource's columns.
- A Create button opens the related create form with the parent filled in, when the related resource has a writable `BelongsTo` (or `MorphTo`) back to the parent.
- `attachable()` adds a dropdown to move existing records to this parent. `detachable()` adds Unlink, which needs a nullable foreign key. Both need `update` on the related record.
- No sorting, delete buttons, inline editing, bulk actions or filters on these lists.

## `HasOne` and `MorphOne`

```php
HasOne::make('Profile')->resource(ProfileResource::class),
HasOne::make('Latest order', 'latestOrder')->resource(OrderResource::class),
```

- Shows the related record's detail fields in a section, with View and Edit links, or a Create button when there is none.
- Nothing stops a second related record being made elsewhere. Add a unique rule on the related resource's foreign key when it must stay one to one.

## `HasManyThrough` and `HasOneThrough`

Read only. No Create button, and `attachable()` and `detachable()` throw. A relationship with `limit()` is not supported.

## Access

Choosing and listing related records needs `viewAny` on the related resource. A related list or section is hidden when the admin cannot list the related resource.
