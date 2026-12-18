<?php

namespace App\Admin;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use WebtopUs\Admin\Dashboard as AdminDashboard;
use WebtopUs\Admin\Widgets\Actions;
use WebtopUs\Admin\Widgets\Breakdown;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Metric;
use WebtopUs\Admin\Widgets\Note;
use WebtopUs\Admin\Widgets\Period;
use WebtopUs\Admin\Widgets\Progress;
use WebtopUs\Admin\Widgets\RecordList;
use WebtopUs\Admin\Widgets\Table;
use WebtopUs\Admin\Widgets\Trend;

class Dashboard extends AdminDashboard
{
    public function widgets(): array
    {
        return [
            Metric::make('Revenue')
                ->sum(OrderResource::class, 'total')
                ->ranges(DateRange::Last30Days, DateRange::Last7Days, DateRange::MonthToDate, DateRange::YearToDate)
                ->currency('EUR')
                ->decimals(0)
                ->icon('dollar-sign')
                ->color('green'),
            Metric::make('Orders')
                ->count(OrderResource::class)
                ->ranges(DateRange::Last30Days, DateRange::Last7Days, DateRange::Today)
                ->icon('shopping-cart')
                ->link(OrderResource::class),
            Metric::make('Average order')
                ->average(OrderResource::class, 'total')
                ->ranges(DateRange::Last30Days, DateRange::Last7Days)
                ->currency('EUR')
                ->icon('trending-up')
                ->color('purple'),
            Metric::make('Refund rate')
                ->value(fn (Period $period): ?float => $this->refundRate($period))
                ->ranges(DateRange::Last30Days, DateRange::Last90Days)
                ->percent()
                ->decimals(1)
                ->lowerIsBetter()
                ->icon('percent')
                ->color('amber'),

            Trend::make('Revenue per day')
                ->sum(OrderResource::class, 'total')
                ->ranges(DateRange::Last30Days, DateRange::Last7Days, DateRange::Last90Days)
                ->currency('EUR')
                ->decimals(0)
                ->area()
                ->icon('chart-line')
                ->width('2/3'),
            Breakdown::make('Orders by status')
                ->count(OrderResource::class)
                ->groupBy('status')
                ->enum(OrderStatus::class)
                ->colors(OrderStatus::colors())
                ->ranges(DateRange::Last30Days, DateRange::AllTime)
                ->icon('chart-pie'),

            RecordList::make('Latest orders')
                ->resource(OrderResource::class)
                ->columns(['number', 'customer', 'status', 'total'])
                ->limit(6)
                ->icon('shopping-cart')
                ->width('2/3'),
            Progress::make('Monthly revenue goal')
                ->sum(OrderResource::class, 'total')
                ->target(15000)
                ->ranges(DateRange::MonthToDate)
                ->currency('EUR')
                ->decimals(0)
                ->icon('star')
                ->width('1/3'),

            Table::make('Best sellers')
                ->columns(['name' => 'Coffee', 'units_sold' => 'Sold', 'stock' => 'In stock'])
                ->numeric('units_sold', 'stock')
                ->rows(fn (): iterable => Product::query()->orderByDesc('units_sold')->limit(5)->get(['name', 'units_sold', 'stock']))
                ->icon('star')
                ->width('1/2'),
            Breakdown::make('Products by category')
                ->count(ProductResource::class)
                ->groupBy('category_id')
                ->labels(fn (array $ids): array => Category::query()->whereKey($ids)->pluck('name', 'id')->all())
                ->bars()
                ->icon('chart-column')
                ->width('1/2'),

            RecordList::make('Running low')
                ->resource(ProductResource::class)
                ->where(fn (Builder $query) => $query->where('status', 'active')->where('stock', '<', 25))
                ->orderBy('stock', 'asc')
                ->columns(['name', 'stock', 'status'])
                ->icon('package')
                ->width('1/2'),
            Actions::make('Shortcuts')
                ->create(OrderResource::class)
                ->create(ProductResource::class)
                ->list(CustomerResource::class)
                ->link('Open the shop', '/', 'external-link')
                ->width('1/4'),
            Note::make('Roasting days')
                ->content('<p>We roast on <strong>Tuesdays and Thursdays</strong>. Orders placed before 10:00 on a roasting day ship the same afternoon.</p><p>Wholesale orders over 5 kg need a day’s notice.</p>')
                ->color('amber')
                ->icon('info')
                ->width('1/4'),
        ];
    }

    /**
     * The share of orders in the period that were refunded.
     */
    private function refundRate(Period $period): ?float
    {
        $orders = $period->constrain(Order::query(), 'created_at')->count();

        if ($orders === 0) {
            return null;
        }

        $refunded = $period->constrain(Order::query(), 'created_at')->where('status', OrderStatus::Refunded)->count();

        return round($refunded / $orders * 100, 1);
    }
}
