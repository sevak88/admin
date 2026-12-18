<?php

namespace App\Admin;

use App\Admin\Fields\StarRating;
use App\Enums\ProductStatus;
use App\Enums\Roast;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Actions\Duplicate;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Code;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\Gallery;
use WebtopUs\Admin\Fields\Image;
use WebtopUs\Admin\Fields\KeyValue;
use WebtopUs\Admin\Fields\Markdown;
use WebtopUs\Admin\Fields\Month;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Price;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Slider;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Filters\BelongsToFilter;
use WebtopUs\Admin\Filters\BooleanFilter;
use WebtopUs\Admin\Filters\NumberRangeFilter;
use WebtopUs\Admin\Filters\SelectFilter;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Search\GlobalSearch;

class ProductResource extends Resource
{
    public static function model(): string
    {
        return Product::class;
    }

    public function icon(): string
    {
        return 'package';
    }

    public function group(): ?string
    {
        return 'catalog';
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
        return (string) $record->getAttribute('name');
    }

    public function columns(): array
    {
        return [
            Image::make('Image')->disk('public'),
            Text::make('Name')->sortable()->searchable(),
            BelongsTo::make('Category')->resource(CategoryResource::class),
            Select::make('Status')->enum(ProductStatus::class)->badges(self::STATUS_COLORS)->inlineEditable(),
            Price::make('Price')->currency('EUR')->sortable(),
            Number::make('Stock')->sortable()->inlineEditable(),
            Boolean::make('Featured', 'is_featured')->inlineEditable(),
            Number::make('Sold', 'units_sold')->sortable(),
        ];
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required', 'string', 'max:120'])->sortable()->searchable(),
            Slug::make('Slug')->from('name')->unique()->rules(['required', 'max:120']),
            Text::make('Tagline')->translatable()->rules(['nullable', 'string', 'max:120'])->searchable()
                ->help('One line under the name in the shop, in every language we sell in.'),
            BelongsTo::make('Category')->resource(CategoryResource::class)->rules(['required']),
            Select::make('Status')
                ->enum(ProductStatus::class)
                ->buttons()
                ->badges(self::STATUS_COLORS)
                ->default('draft')
                ->rules(['required'])
                ->help('Only active products can be bought.'),
            BelongsToMany::make('Tags')->resource(TagResource::class)->rules(['max:4']),
            Boolean::make('Featured on the home page', 'is_featured'),

            Tab::make('Coffee', [
                Select::make('Roast')
                    ->enum(Roast::class)
                    ->radio()
                    ->inline()
                    ->descriptions([
                        'light' => 'Bright and fruity, best as filter.',
                        'medium' => 'Sweet and round, for any brewer.',
                        'dark' => 'Rich and bold, great with milk.',
                    ]),
                Text::make('Origin')->rules(['nullable', 'string', 'max:120'])->searchable()
                    ->help('Region and country, such as Huila, Colombia.'),
                Select::make('Process')->options(['washed' => 'Washed', 'natural' => 'Natural', 'honey' => 'Honey']),
                Select::make('Tasting notes')
                    ->options(self::TASTING_NOTES)
                    ->multiple()
                    ->rules(['max:4'])
                    ->help('Up to four, in the order they appear in the cup.'),
                Slider::make('Intensity')->min(1)->max(10)->suffix(' / 10'),
                StarRating::make('Staff rating', 'rating')->rules(['nullable'])
                    ->help('How the team rates it at the weekly cupping.'),
            ]),

            Tab::make('Pricing & stock', [
                Price::make('Price')->currency('EUR')->min(0)->rules(['required'])->sortable(),
                Price::make('Compare-at price', 'compare_at_price')->currency('EUR')->min(0)
                    ->help('The old price, shown crossed out while the product is on sale.'),
                Text::make('SKU', 'sku')->rules(fn (?Model $record): array => ['required', 'string', 'max:32', Rule::unique('products', 'sku')->ignore($record)])->searchable(),
                Number::make('Stock')->min(0)->sortable(),
                Number::make('Weight', 'weight_grams')->min(0)->step(5)->suffix(' g'),
                Date::make('Released on', 'released_on')->sortable(),
                Month::make('Best before', 'best_before'),
                Number::make('Sold', 'units_sold')->readonly()->hideWhenCreating()->sortable(),
            ])->key('pricing'),

            Tab::make('Description', [
                RichText::make('Description')->rules(['nullable', 'string', 'max:20000']),
                Repeater::make('Brew guide', 'brew_guide')
                    ->fields([
                        Select::make('Method')->options(['Pour over' => 'Pour over', 'AeroPress' => 'AeroPress', 'French press' => 'French press', 'Espresso' => 'Espresso'])->rules(['required']),
                        Number::make('Dose (g)', 'dose')->min(1)->max(100),
                        Number::make('Water (ml)', 'water')->min(10)->max(2000),
                        Text::make('Brew time', 'time')->rules(['nullable', 'max:10']),
                        RichText::make('Notes')->rules(['nullable', 'string', 'max:2000']),
                    ])
                    ->itemLabel('method')
                    ->maxItems(4)
                    ->help('Recipes printed on the product page.'),
                KeyValue::make('Specifications')
                    ->keyLabel('Detail')
                    ->maxRows(8)
                    ->help('Listed beside the photo in the shop.'),
                BelongsToMany::make('In the box', 'contents')
                    ->resource(ProductResource::class)
                    ->scopeOptions(fn (Builder $query): Builder => $query->where('status', 'active'))
                    ->pivotFields([
                        Number::make('Quantity')->min(1)->default(1)->rules(['required', 'integer']),
                        Select::make('Grind')->options(['whole' => 'Whole bean', 'filter' => 'Filter', 'espresso' => 'Espresso']),
                    ])
                    ->help('For gift sets: what is packed, and how the coffee is ground.'),
                Markdown::make('Story')->rows(8)->help('Printed on the card in the parcel.'),
                Code::make('Shop data', 'shop_data')->json()->rows(8)->help('Extra settings the shop’s theme reads.'),
            ]),

            Tab::make('Images', [
                Image::make('Image')->disk('public')->directory('products')->rules(['max:4096'])
                    ->help('The bag shot, on a plain background. Square images work best.'),
                Gallery::make('Gallery')->disk('public')->directory('products/gallery')->altText()->maxFiles(8)->rules(['max:4096']),
            ]),
        ];
    }

    public function filters(): array
    {
        return [
            BelongsToFilter::make('Category')->resource(CategoryResource::class),
            SelectFilter::make('Status')->enum(ProductStatus::class),
            SelectFilter::make('Roast')->enum(Roast::class)->multiple(),
            SelectFilter::make('Stock', 'stock_level')
                ->options(['in_stock' => 'In stock', 'low' => 'Running low (under 20)', 'out' => 'Sold out'])
                ->query(fn (Builder $query, string $level): Builder => match ($level) {
                    'in_stock' => $query->where('stock', '>', 0),
                    'low' => $query->whereBetween('stock', [1, 19]),
                    default => $query->where('stock', 0),
                }),
            NumberRangeFilter::make('Price')->step(0.5),
            BooleanFilter::make('Featured', 'is_featured'),
        ];
    }

    public function bulkActions(): array
    {
        return [
            BulkAction::make('Feature on home page', 'feature')
                ->icon('star')
                ->handle(function (Collection $products): ActionResult {
                    $products->each->update(['is_featured' => true]);

                    return ActionResult::message("Featured {$products->count()} products");
                }),
            BulkAction::make('Change prices', 'prices')
                ->icon('percent')
                ->confirm('New prices for :count products, rounded to whole cents.')
                ->fields([
                    Slider::make('Change')->min(-50)->max(50)->step(5)->suffix('%')->default(10)->rules(['required']),
                    Boolean::make('Show the old price crossed out', 'keep'),
                ])
                ->handle(function (Collection $products, array $data): ActionResult {
                    $products->each(fn (Product $product): bool => $product->update([
                        'price' => round((float) $product->price * (1 + $data['change'] / 100), 2),
                        'compare_at_price' => $data['keep'] ? $product->price : $product->compare_at_price,
                    ]));

                    return ActionResult::message("Changed {$products->count()} prices");
                }),
            BulkAction::make('Move to category', 'move')
                ->icon('folder')
                ->fields([
                    BelongsTo::make('Category')->resource(CategoryResource::class)->rules(['required']),
                    BelongsToMany::make('Add tags', 'tags')->resource(TagResource::class),
                ])
                ->handle(function (Collection $products, array $data): ActionResult {
                    $products->each(function (Product $product) use ($data): void {
                        $product->category()->associate($data['category'])->save();
                        $product->tags()->syncWithoutDetaching($data['tags']);
                    });

                    return ActionResult::message("Moved {$products->count()} products to {$data['category']->name}");
                }),
            BulkAction::make('Archive')
                ->icon('box')
                ->confirm('Archive :count products? They stop showing in the shop.')
                ->handle(function (Collection $products): ActionResult {
                    $products->each->update(['status' => ProductStatus::Archived, 'is_featured' => false]);

                    return ActionResult::message("Archived {$products->count()} products");
                }),
            BulkAction::delete(),
        ];
    }

    public function duplicate(): ?Duplicate
    {
        return Duplicate::make()
            ->except(['sku', 'units_sold', 'released_on'])
            ->using(fn (array $values): array => [...$values, 'name' => "{$values['name']} (copy)", 'status' => ProductStatus::Draft->value, 'is_featured' => false]);
    }

    public function export(): ?Export
    {
        return Export::make()
            ->columns(['name', 'sku', 'category', 'status', 'roast', 'origin', 'price', 'stock', 'units_sold'])
            ->filename('products');
    }

    public function audit(): ?Audit
    {
        return Audit::make()->except(['units_sold']);
    }

    public function globalSearch(): ?GlobalSearch
    {
        return GlobalSearch::make()->subtitle(fn (Product $product): string => (string) $product->origin ?: (string) $product->sku);
    }

    private const STATUS_COLORS = ['draft' => 'gray', 'active' => 'green', 'archived' => 'amber'];

    private const TASTING_NOTES = [
        'jasmine' => 'Jasmine', 'bergamot' => 'Bergamot', 'lemon' => 'Lemon', 'red apple' => 'Red apple', 'caramel' => 'Caramel',
        'cocoa' => 'Cocoa', 'blackcurrant' => 'Blackcurrant', 'grapefruit' => 'Grapefruit', 'tomato' => 'Tomato', 'peach' => 'Peach',
        'honey' => 'Honey', 'black tea' => 'Black tea', 'blueberry' => 'Blueberry', 'strawberry' => 'Strawberry',
        'dark chocolate' => 'Dark chocolate', 'hazelnut' => 'Hazelnut', 'milk chocolate' => 'Milk chocolate', 'brown sugar' => 'Brown sugar',
        'cedar' => 'Cedar', 'molasses' => 'Molasses', 'orange' => 'Orange', 'cranberry' => 'Cranberry', 'cola' => 'Cola',
        'raw sugar' => 'Raw sugar', 'toffee' => 'Toffee', 'almond' => 'Almond', 'nougat' => 'Nougat', 'smoke' => 'Smoke',
        'black cherry' => 'Black cherry', 'pecan' => 'Pecan', 'cherry' => 'Cherry', 'praline' => 'Praline', 'cocoa nib' => 'Cocoa nib',
        'walnut' => 'Walnut', 'raspberry' => 'Raspberry', 'lime' => 'Lime', 'cane sugar' => 'Cane sugar', 'plum' => 'Plum',
        'vanilla' => 'Vanilla', 'roasted nuts' => 'Roasted nuts', 'dates' => 'Dates', 'apricot' => 'Apricot',
    ];
}
