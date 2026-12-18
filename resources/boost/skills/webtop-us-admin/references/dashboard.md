# Dashboard

Full guides: [The dashboard](https://admin.webtop.us/docs/dashboard/), [Metrics and progress](https://admin.webtop.us/docs/dashboard/metrics.html), [Charts](https://admin.webtop.us/docs/dashboard/charts.html), [Record lists and tables](https://admin.webtop.us/docs/dashboard/lists.html), [Notes and shortcuts](https://admin.webtop.us/docs/dashboard/notes-and-shortcuts.html), [Your own widgets](https://admin.webtop.us/docs/extend/widgets-and-filters.html).

Admins land on the dashboard after logging in. List its widgets in `app/Admin/Dashboard.php`, which is found automatically:

```php
namespace App\Admin;

use WebtopUs\Admin\Dashboard as AdminDashboard;
use WebtopUs\Admin\Widgets\Breakdown;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Metric;
use WebtopUs\Admin\Widgets\RecordList;
use WebtopUs\Admin\Widgets\Trend;

class Dashboard extends AdminDashboard
{
    public function widgets(): array
    {
        return [
            Metric::make('New orders')->count(OrderResource::class)->ranges(DateRange::Last30Days, DateRange::Last7Days)->icon('shopping-cart'),
            Metric::make('Revenue')->sum(OrderResource::class, 'total')->currency('EUR')->ranges(DateRange::MonthToDate),
            Trend::make('Orders per day')->count(OrderResource::class)->ranges(DateRange::Last30Days)->area(),
            Breakdown::make('Orders by status')->count(OrderResource::class)->groupBy('status')->enum(OrderStatus::class),
            RecordList::make('Latest orders')->resource(OrderResource::class)->limit(5),
        ];
    }
}
```

A dashboard elsewhere is registered with `Admin::dashboard(MyDashboard::class)` in a service provider.

## Access

Widgets over a resource read through its `query()`, so scoping applies, and show only to admins with `viewAny` on it. Each widget loads its own data in a separate request. Never read `request()->user()` in a widget callback: use `$this->viewer` in a widget class, or the arguments the callback gets.

## Every widget

| Method | Effect |
| --- | --- |
| `make('Label', 'key')` | Keys default to the slugged label, and must be unique on the dashboard |
| `width('1/4')` | `1/4`, `1/3`, `1/2`, `2/3`, `3/4` or `full` |
| `help('text')`, `icon('name')` | Text at the bottom, a Lucide icon |
| `canSee(fn (AdminUser $user): bool)` | Only some admins see it |
| `permission('reports.view')` | With roles on, needs this permission instead of `viewAny` on the resource. The widget still reads through the resource's `query()`, but skips the policy's `viewAny`, so a limit written only in that policy must also be in `query()` |
| `cacheFor(300)` | Caches the data per admin, in seconds |
| `refreshEvery(60)` | Reloads while the tab is visible, at least 10 seconds |

## Widgets

| Widget | Shows | Main methods |
| --- | --- | --- |
| `Metric` | One number with the change from the previous period | `count($resource)`, `sum($resource, 'column')`, `average()`, `min()`, `max()`, `value(fn (Period $period, DateRange $range))`, `ranges(...)`, `defaultRange()`, `withoutComparison()`, `currency()`, `percent()`, `decimals()`, `lowerIsBetter()`, `color()`, `link($resource or '/url')`, `dateColumn('paid_at')` |
| `Trend` | A line, area or bar chart over time | As `Metric`, except `link()` and `withoutComparison()`, plus `line()`, `area()`, `bars()`, `unit(TrendUnit::Week)`, `withoutTotal()`. `value()` callbacks get `(Period, TrendUnit, DateRange)` and return totals keyed by step |
| `Breakdown` | A donut or bar chart by group | An aggregate plus `groupBy('column')`, `labels([...] or fn (array $keys): array)`, `enum()`, `colors([...])`, `limit(5)`, `donut()`, `bars()` |
| `RecordList` | The latest records of a resource | `resource()`, `limit()` up to 25, `where(fn (Builder $q))`, `latest('paid_at')`, `orderBy('column', 'asc')`, `columns(['attribute', ...])`, `withoutListLink()` |
| `Progress` | A value against a target | An aggregate or `value()`, plus `target(50000 or fn)` |
| `Table` | Rows from your own code | `columns(['key' => 'Heading'])`, `rows(fn (Period $period, DateRange $range): iterable)`, `numeric('col', ...)`, up to 100 rows |
| `Note` | Sanitized HTML | `content('<p>...</p>' or fn (?AdminUser $user): string)`, `color()` |
| `Actions` | Shortcut buttons | `create($resource)`, `list($resource)`, `link('Label', '/url', 'icon')` |

- `DateRange` cases: `Today`, `Last7Days`, `Last30Days`, `Last90Days`, `Last365Days`, `MonthToDate`, `QuarterToDate`, `YearToDate`, `AllTime`. The first in `ranges()` is the default, unless `defaultRange(DateRange::Last7Days)` names another of them. `Metric`, `Trend`, `Breakdown`, `Progress` and `Table` take ranges.
- Without ranges a metric shows all time. With them it compares each range with the previous period, unless `withoutComparison()`.
- `RecordList` shows the newest records by primary key unless `latest()` or `orderBy()` says otherwise.
- Aggregates filter by `created_at` unless `dateColumn()` says otherwise.
- `Trend` groups by date in SQLite, MySQL, MariaDB and PostgreSQL. On other databases, use `value()`.
- Colours: `gray`, `blue`, `green`, `red`, `amber`, `purple`.
- `Table` rows and `value()` callbacks run your own queries with no policy check, so limit those widgets with `canSee()` or `permission()` when needed.
- `RecordList` columns must be list columns of the resource.
- `WebtopUs\Admin\Widgets\Note` is not the form's `WebtopUs\Admin\Fields\Note`.

## A widget type of your own

Extend `WebtopUs\Admin\Widgets\Widget` with `component()`, `data(array $parameters)`, `dataRules()` for every query parameter the data reads, and `meta()`. Register its Vue component with `window.Admin.widget('name', Component)` in the shared build, see [customising.md](customising.md#publishing-and-the-shared-build). A widget that reads a resource must read through its `query()` and check access in `isVisibleTo()`, calling the parent.
