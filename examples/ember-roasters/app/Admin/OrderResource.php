<?php

namespace App\Admin;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Columns;
use WebtopUs\Admin\Fields\Country;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\DateTime;
use WebtopUs\Admin\Fields\Heading;
use WebtopUs\Admin\Fields\Location;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Price;
use WebtopUs\Admin\Fields\Rating;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Filters\BelongsToFilter;
use WebtopUs\Admin\Filters\DateRangeFilter;
use WebtopUs\Admin\Filters\NumberRangeFilter;
use WebtopUs\Admin\Filters\SelectFilter;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Search\GlobalSearch;

class OrderResource extends Resource
{
    public static function model(): string
    {
        return Order::class;
    }

    public function icon(): string
    {
        return 'shopping-cart';
    }

    public function group(): ?string
    {
        return 'sales';
    }

    /**
     * First in its group, above the less used screens.
     */
    public function navigationOrder(): int
    {
        return -10;
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('number');
    }

    public function columns(): array
    {
        return [
            Text::make('Number')->sortable()->searchable(),
            BelongsTo::make('Customer')->resource(CustomerResource::class),
            Select::make('Status')->enum(OrderStatus::class)->badges(OrderStatus::colors()),
            Select::make('Payment', 'payment_method')->options(self::PAYMENT_METHODS),
            Price::make('Total')->currency('EUR')->sortable(),
            DateTime::make('Placed', 'created_at')->sortable(),
        ];
    }

    public function fields(): array
    {
        return [
            Text::make('Number')
                ->rules(fn (?Model $record): array => ['required', 'string', 'max:16', Rule::unique('orders', 'number')->ignore($record)])
                ->sortable()
                ->searchable(),
            BelongsTo::make('Customer')->resource(CustomerResource::class)->rules(['required']),
            Select::make('Status')->enum(OrderStatus::class)->badges(OrderStatus::colors())->default('pending')->rules(['required']),
            Date::make('Shipped on', 'shipped_on')->showWhen('status', ['shipped', 'delivered']),
            DateTime::make('Placed', 'created_at')->readonly()->hideWhenCreating()->sortable(),

            Tab::make('Items', [
                Repeater::make('Items')
                    ->fields([
                        Text::make('Product')->rules(['required', 'string', 'max:120']),
                        Text::make('SKU', 'sku')->rules(['nullable', 'string', 'max:32']),
                        Number::make('Quantity')->min(1)->max(99)->rules(['required']),
                        Price::make('Unit price', 'unit_price')->currency('EUR')->min(0)->rules(['required']),
                    ])
                    ->itemLabel('product')
                    ->minItems(1),
                Heading::make('Totals')->description('With VAT, in euros.'),
                Columns::make([
                    Price::make('Subtotal')->currency('EUR')->min(0)->rules(['required']),
                    Price::make('Shipping')->currency('EUR')->min(0),
                    Price::make('Total')->currency('EUR')->min(0)->rules(['required'])->sortable(),
                ]),
            ]),

            Tab::make('Payment & delivery', [
                Select::make('Payment method', 'payment_method')->options(self::PAYMENT_METHODS)->radio()->inline()->rules(['required']),
                Select::make('Shipping method', 'shipping_method')
                    ->options(self::SHIPPING_METHODS)
                    ->radio()
                    ->descriptions(self::SHIPPING_DESCRIPTIONS)
                    ->rules(['required'])
                    ->dependsOn('customer', fn (Select $field, array $values): ?Select => $this->shippingFor($field, $values['customer'] ?? null)),
                Textarea::make('Notes')->rows(3)->rules(['nullable', 'string', 'max:2000'])
                    ->help('Delivery instructions from the customer.'),
                Location::make('Drop-off point', 'drop_off')->json()->search()->hideFromIndex()
                    ->help('Where the courier leaves the parcel, if not at the door.'),
                Rating::make('Review')->showWhen('status', 'delivered')->help('What the customer thought of the order.'),
            ])->key('delivery'),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('Status')->enum(OrderStatus::class)->multiple(),
            SelectFilter::make('Payment', 'payment_method')->options(self::PAYMENT_METHODS),
            NumberRangeFilter::make('Total')->step(0.01),
            DateRangeFilter::make('Placed', 'created_at'),
            BelongsToFilter::make('Customer')->resource(CustomerResource::class),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('Mark as shipped', 'ship')
                ->icon('truck')
                ->visibleWhen(fn (Order $order): bool => $order->status === OrderStatus::Paid)
                ->handle(function (Order $order): ActionResult {
                    $order->update(['status' => OrderStatus::Shipped, 'shipped_on' => now()]);

                    return ActionResult::message("Order {$order->number} is on its way");
                }),
            Action::link('Track parcel', fn (Order $order): string => 'https://parcels.example.com/track/'.$order->number)
                ->icon('external-link')
                ->newTab()
                ->visibleWhen(fn (Order $order): bool => $order->status === OrderStatus::Shipped),
            Action::make('Refund')
                ->icon('dollar-sign')
                ->destructive()
                ->confirm('The money goes back to the customer. This cannot be undone.')
                ->visibleWhen(fn (Order $order): bool => in_array($order->status, [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Delivered], true))
                ->fields([
                    Columns::make([
                        Price::make('Amount')->currency('EUR')->min(0.01)
                            ->rules(fn (?Order $order): array => ['required', ...($order === null ? [] : ["max:{$order->total}"])]),
                        Select::make('Reason')->options(self::REFUND_REASONS)->rules(['required']),
                    ]),
                    Textarea::make('Note')->rows(3)->showWhen('reason', 'other')->rules(['required', 'max:500']),
                    Boolean::make('Email the customer', 'notify')->default(true),
                ])
                ->fillUsing(fn (Order $order): array => ['amount' => $order->total])
                ->auditData()
                ->handle(function (Order $order, array $data): ActionResult {
                    $order->update(['status' => OrderStatus::Refunded]);

                    return ActionResult::message("Refunded €{$data['amount']} for order {$order->number}");
                }),
            Action::make('Packing list')
                ->standalone()
                ->icon('download')
                ->handle(fn (): StreamedResponse => $this->packingList()),
        ];
    }

    public function bulkActions(): array
    {
        return [
            BulkAction::make('Mark as shipped', 'ship')
                ->icon('truck')
                ->confirm('Mark :count orders as shipped today?')
                ->handle(function (Collection $orders): ActionResult {
                    $paid = $orders->where('status', OrderStatus::Paid);
                    $paid->each->update(['status' => OrderStatus::Shipped, 'shipped_on' => now()]);

                    if ($paid->isEmpty()) {
                        return ActionResult::error('None of the selected orders are paid and waiting.');
                    }

                    return ActionResult::message("Shipped {$paid->count()} of {$orders->count()} orders");
                }),
        ];
    }

    public function export(): ?Export
    {
        return Export::make()
            ->columns(['number', 'customer', 'status', 'payment_method', 'subtotal', 'shipping', 'total', 'created_at'])
            ->filename('orders');
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }

    /**
     * Every paid order waiting to be packed, as a CSV for the packing bench.
     */
    private function packingList(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Order', 'Customer', 'Product', 'Quantity']);

            Order::query()->with('customer')->where('status', OrderStatus::Paid)->oldest()->each(function (Order $order) use ($output): void {
                foreach ($order->items ?? [] as $item) {
                    fputcsv($output, [$order->number, $order->customer?->name, $item['product'] ?? '', $item['quantity'] ?? 1]);
                }
            });

            fclose($output);
        }, 'packing-list-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function globalSearch(): ?GlobalSearch
    {
        return GlobalSearch::make()->subtitle(fn (Order $order): string => (string) $order->customer?->name);
    }

    /**
     * Pickup is only offered to customers in Germany, where the roastery is.
     */
    private function shippingFor(Select $field, mixed $customerId): ?Select
    {
        $customer = filter_var($customerId, FILTER_VALIDATE_INT) ? Customer::query()->find($customerId) : null;

        if ($customer === null || $customer->country === 'DE') {
            return null;
        }

        $methods = array_diff_key(self::SHIPPING_METHODS, ['pickup' => true]);

        return $field
            ->options($methods)
            ->descriptions(array_intersect_key(self::SHIPPING_DESCRIPTIONS, $methods))
            ->help("Pickup is only for customers in Germany. {$customer->name} is in ".Country::all()[$customer->country].'.');
    }

    private const SHIPPING_METHODS = ['standard' => 'Standard', 'express' => 'Express', 'pickup' => 'Pickup'];

    private const SHIPPING_DESCRIPTIONS = [
        'standard' => '2 to 4 working days. Free from €40.',
        'express' => 'Next working day, for €9.90.',
        'pickup' => 'Collect from the roastery bar in Hamburg.',
    ];

    private const REFUND_REASONS = ['damaged' => 'Damaged in transit', 'late' => 'Arrived too late', 'wrong' => 'Wrong item', 'other' => 'Something else'];

    private const PAYMENT_METHODS = ['card' => 'Card', 'paypal' => 'PayPal', 'bank_transfer' => 'Bank transfer'];
}
