<?php

namespace App\Admin;

use App\Enums\OrderStatus;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Fields\Address;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Columns;
use WebtopUs\Admin\Fields\Computed;
use WebtopUs\Admin\Fields\Country;
use WebtopUs\Admin\Fields\DateTime;
use WebtopUs\Admin\Fields\Email;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\Hidden;
use WebtopUs\Admin\Fields\Locale;
use WebtopUs\Admin\Fields\Note;
use WebtopUs\Admin\Fields\Phone;
use WebtopUs\Admin\Fields\Section;
use WebtopUs\Admin\Fields\Tags;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Fields\Timezone;
use WebtopUs\Admin\Fields\Year;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Search\GlobalSearch;

class CustomerResource extends Resource
{
    /** The countries the roastery ships to. */
    private const MARKETS = ['AT', 'BE', 'HR', 'CZ', 'DK', 'FI', 'FR', 'DE', 'IE', 'IT', 'NL', 'NO', 'PL', 'PT', 'RO', 'ES', 'SE', 'CH', 'GB'];

    private const LANGUAGES = ['en', 'de', 'fr', 'it', 'es', 'nl', 'pl', 'pt', 'cs', 'da', 'fi', 'hr', 'nb', 'ro', 'sv'];

    public static function model(): string
    {
        return Customer::class;
    }

    public function icon(): string
    {
        return 'users';
    }

    public function group(): ?string
    {
        return 'sales';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Section::make('Contact', [
                Text::make('Name')->rules(['required', 'string', 'max:120'])->sortable()->searchable(),
                Columns::make([
                    Email::make('Email')->rules(fn (?Model $record): array => ['required', 'max:255', Rule::unique('customers', 'email')->ignore($record)])->searchable(),
                    Phone::make('Phone')->rules(['max:32'])->hideFromIndex(),
                ]),
                Columns::make([
                    Text::make('Company')->rules(['nullable', 'string', 'max:120'])->searchable(),
                    Year::make('Partner since', 'partner_since')->min(2015)->max((int) date('Y'))->showWhenFilled('company')->hideFromIndex(),
                ]),
                Note::make('Wholesale customers get an invoice instead of a card payment.')->showWhenFilled('company'),
                Computed::make('Total spent')
                    ->using(fn (Customer $customer): string => number_format((float) $customer->orders->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Refunded])->sum('total'), 2))
                    ->with('orders')
                    ->prefix('€'),
            ]),
            Section::make('Location', [
                Columns::make([
                    Country::make('Country')->only(self::MARKETS)->first(['DE'])->rules(['required'])->sortable(),
                    Text::make('City')->rules(['required', 'string', 'max:120'])->sortable(),
                ]),
                Address::make('Street address', 'address')
                    ->coordinates('latitude', 'longitude')
                    ->parts(['postcode' => 'postcode'])
                    ->countries(self::MARKETS)
                    ->hideFromIndex()
                    ->help('Start typing, then choose the address to place it on the map.'),
                Columns::make([
                    Locale::make('Language')->only(self::LANGUAGES)->first(['en', 'de'])->hideFromIndex(),
                    Timezone::make('Timezone')->withOffsets()->hideFromIndex()->help('So we never call at night.'),
                ]),
            ])->description('Where we ship, and when we can call.'),
            Section::make('Marketing', [
                Tags::make('Interests')
                    ->suggestions(['espresso', 'filter', 'decaf', 'single origin', 'brewing gear', 'gifts', 'workshops'])
                    ->maxTags(5)
                    ->hideFromIndex()
                    ->help('What they like to hear about.'),
                Boolean::make('Marketing emails', 'marketing_opt_in')->help('The customer agreed to receive our newsletter.'),
            ])->collapsible(),
            Section::make('Internal', [
                Textarea::make('Notes')->rows(3)->rules(['nullable', 'string', 'max:2000']),
                Hidden::make('Source')->default('admin')->rules(['in:shop,admin']),
                DateTime::make('Customer since', 'created_at')->readonly()->hideWhenCreating()->hideWhenUpdating()->sortable(),
            ])->collapsed(),
            HasMany::make('Orders')->resource(OrderResource::class)->perPage(5),
        ];
    }

    public function globalSearch(): ?GlobalSearch
    {
        return GlobalSearch::make()->subtitle(fn (Customer $customer): string => (string) $customer->email);
    }
}
