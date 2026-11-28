<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use Sevak88\Admin\Dashboard;
use Sevak88\Admin\Widgets\DateRange;
use Sevak88\Admin\Widgets\Metric;
use Sevak88\Admin\Widgets\Period;

class MetricsDashboard extends Dashboard
{
    public function widgets(): array
    {
        return [
            Metric::make('Posts')
                ->count(PostResource::class)
                ->ranges(DateRange::Last7Days, DateRange::Last30Days, DateRange::AllTime)
                ->icon('file-text')
                ->color('blue')
                ->link(PostResource::class)
                ->help('Posts that are not archived.'),
            Metric::make('Total views')->sum(PostResource::class, 'views')->withoutComparison()->suffix('views'),
            Metric::make('Revenue')
                ->value(fn (Period $period, DateRange $range): float => $period->end->lessThan(now()->subDay()) ? 100.0 : 150.5)
                ->ranges(DateRange::MonthToDate)
                ->currency('eur')
                ->decimals(2)
                ->link('/reports')
                ->width('1/2'),
            Metric::make('Editor notes')
                ->value(fn (): int => 7)
                ->canSee(fn (Authenticatable $user): bool => $user instanceof User && $user->isEditor()),
        ];
    }
}
