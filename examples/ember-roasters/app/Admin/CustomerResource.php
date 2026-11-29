<?php

namespace App\Admin;

use App\Enums\OrderStatus;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Computed;
use Sevak88\Admin\Fields\DateTime;
use Sevak88\Admin\Fields\Email;
use Sevak88\Admin\Fields\HasMany;
use Sevak88\Admin\Fields\Hidden;
use Sevak88\Admin\Fields\Phone;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Tags;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Textarea;
use Sevak88\Admin\Resource;
use Sevak88\Admin\Search\GlobalSearch;

class CustomerResource extends Resource
{
    public const COUNTRIES = [
        'AT' => 'Austria', 'BE' => 'Belgium', 'HR' => 'Croatia', 'CZ' => 'Czechia', 'DK' => 'Denmark', 'FI' => 'Finland',
        'FR' => 'France', 'DE' => 'Germany', 'IE' => 'Ireland', 'IT' => 'Italy', 'NL' => 'Netherlands', 'NO' => 'Norway',
        'PL' => 'Poland', 'PT' => 'Portugal', 'RO' => 'Romania', 'ES' => 'Spain', 'SE' => 'Sweden', 'CH' => 'Switzerland',
        'GB' => 'United Kingdom',
    ];

    public static function model(): string
    {
        return Customer::class;
    }

    public function icon(): string
    {
        return 'users';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required', 'string', 'max:120'])->sortable()->searchable(),
            Email::make('Email')->rules(fn (?Model $record): array => ['required', 'max:255', Rule::unique('customers', 'email')->ignore($record)])->searchable(),
            Phone::make('Phone')->rules(['max:32'])->hideFromIndex(),
            Text::make('Company')->rules(['nullable', 'string', 'max:120'])->searchable(),
            Select::make('Country')->options(self::COUNTRIES)->rules(['required'])->sortable(),
            Text::make('City')->rules(['required', 'string', 'max:120'])->sortable(),
            Computed::make('Total spent')
                ->using(fn (Customer $customer): string => number_format((float) $customer->orders->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Refunded])->sum('total'), 2))
                ->with('orders')
                ->prefix('€'),
            Tags::make('Interests')
                ->suggestions(['espresso', 'filter', 'decaf', 'single origin', 'brewing gear', 'gifts', 'workshops'])
                ->maxTags(5)
                ->hideFromIndex()
                ->help('What they like to hear about.'),
            Hidden::make('Source')->default('admin')->rules(['in:shop,admin']),
            Boolean::make('Marketing emails', 'marketing_opt_in')->help('The customer agreed to receive our newsletter.'),
            Textarea::make('Notes')->rows(3)->rules(['nullable', 'string', 'max:2000']),
            DateTime::make('Customer since', 'created_at')->readonly()->hideWhenCreating()->hideWhenUpdating()->sortable(),
            HasMany::make('Orders')->resource(OrderResource::class)->perPage(5),
        ];
    }

    public function globalSearch(): ?GlobalSearch
    {
        return GlobalSearch::make()->subtitle(fn (Customer $customer): string => (string) $customer->email);
    }
}
