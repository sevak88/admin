<?php

namespace App\Admin;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Actions\ActionResult;
use Sevak88\Admin\Actions\BulkAction;
use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Color;
use Sevak88\Admin\Fields\HasMany;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Slug;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Textarea;
use Sevak88\Admin\Ordering\Reorder;
use Sevak88\Admin\Resource;

class CategoryResource extends Resource
{
    public static function model(): string
    {
        return Category::class;
    }

    public function icon(): string
    {
        return 'folder';
    }

    public function group(): ?string
    {
        return 'catalog';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    /**
     * Categories are dragged into the order of the shop menu, and nested up to three levels: Coffee, Single origin, Africa.
     */
    public function reorder(): ?Reorder
    {
        return Reorder::make('sort_order')->nested('parent_id')->maxDepth(3);
    }

    public function bulkActions(): array
    {
        return [
            BulkAction::make('Show in shop', 'show')
                ->icon('eye')
                ->handle(function (Collection $categories): ActionResult {
                    $categories->each->update(['is_visible' => true]);

                    return ActionResult::message("Showing {$categories->count()} categories in the shop");
                }),
            BulkAction::make('Hide from shop', 'hide')
                ->icon('eye-off')
                ->confirm('Hide :count categories from the shop menu? Their products stay on sale.')
                ->handle(function (Collection $categories): ActionResult {
                    $categories->each->update(['is_visible' => false]);

                    return ActionResult::message("Hid {$categories->count()} categories from the shop");
                }),
        ];
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required', 'string', 'max:255'])->sortable()->searchable(),
            Slug::make('Slug')->from('name')->unique()->rules(['required', 'max:255'])->hideFromIndex(),
            BelongsTo::make('Parent')->resource(self::class)->hideFromIndex()
                ->help('The category this one is listed under in the shop menu. Leave it empty for the top level.'),
            Textarea::make('Description')->rows(3)->rules(['nullable', 'string', 'max:1000'])
                ->help('Shown at the top of the category page in the shop.'),
            Color::make('Color')->help('Used for the category badge and its products.'),
            Number::make('Position', 'sort_order')->min(0)->step(10)->sortable()
                ->help('Lower numbers come first among the categories with the same parent. Drag categories on the list to change it.'),
            Boolean::make('Visible in shop', 'is_visible')->default(true)->inlineEditable(),
            HasMany::make('Products')->resource(ProductResource::class)->perPage(5),
        ];
    }
}
