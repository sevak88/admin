# List filters

Full guides: [Filters](https://admin.webtop.us/docs/records/filters.html), [Your own widgets and filters](https://admin.webtop.us/docs/extend/widgets-and-filters.html).

`filters()` adds a Filters panel to the list. Values are kept in the URL, so a filtered list can be linked, and exports use them too.

```php
use Illuminate\Database\Eloquent\Builder;
use WebtopUs\Admin\Filters\BelongsToFilter;
use WebtopUs\Admin\Filters\BooleanFilter;
use WebtopUs\Admin\Filters\DateRangeFilter;
use WebtopUs\Admin\Filters\NumberRangeFilter;
use WebtopUs\Admin\Filters\SelectFilter;

public function filters(): array
{
    return [
        SelectFilter::make('Status')->enum(OrderStatus::class)->multiple(),
        BooleanFilter::make('Paid', 'is_paid'),
        NumberRangeFilter::make('Total')->step(0.01),
        DateRangeFilter::make('Ordered', 'created_at'),
        BelongsToFilter::make('Customer')->resource(CustomerResource::class),
        SelectFilter::make('Size', 'size_band')
            ->options(['small' => 'Under 10 items', 'large' => '100 or more'])
            ->query(fn (Builder $query, string $band) => $band === 'small'
                ? $query->where('items', '<', 10)
                : $query->where('items', '>=', 100)),
    ];
}
```

| Filter | Matches | Options |
| --- | --- | --- |
| `SelectFilter` | One value, or any of several with `multiple()` | `options([...] or Closure)`, `enum(Enum::class)`, `multiple()` |
| `BooleanFilter` | Yes or No | None |
| `DateRangeFilter` | From and to dates, either open, both days included. Works on datetime columns | None |
| `NumberRangeFilter` | Minimum and maximum, either open, both included | `step()` |
| `BelongsToFilter` | One related record. The column argument is the relationship name | `resource(Resource::class)`, required |

Every filter also has:

| Method | Effect |
| --- | --- |
| `make('Label', 'column')` | The column defaults to the label in snake case, and is also the URL key: lowercase letters, digits and underscores |
| `query(fn (Builder $query, $value))` | Replaces the default matching. Use it for anything that is not one column, and any key then works |
| `default($value)` | Applied until someone changes it |
| `canSee(fn (AdminUser $user): bool)` | Only some admins get the filter |

- Filters run inside the resource's `query()`, so scoping still applies. Each runs in its own `where` group, so `orWhere()` in `query()` cannot escape.
- `BelongsToFilter` choices come from the related resource's `query()`, and need a `BelongsTo` relationship of that name on the model.
- Keys must be unique per resource.

## A filter type of your own

Extend `WebtopUs\Admin\Filters\Filter` with `component()`, `rules()` for every part of the value, `apply(Builder $query, $value)` and `valueLabel($value)` for the chip text. Register a Vue control with `window.Admin.filter('name', Component)` in the shared build described in [customising.md](customising.md#publishing-and-the-shared-build). Most needs are covered by a core filter with `query()`, so try that first.
