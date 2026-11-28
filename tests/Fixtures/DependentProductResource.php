<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\BelongsToMany;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Textarea;
use Sevak88\Admin\Resource;

/**
 * Fields changed by dependsOn(): a select whose options shrink while the
 * product is out of stock, and relationship fields whose choices follow a
 * search term typed in the description.
 */
class DependentProductResource extends Resource
{
    public static function model(): string
    {
        return Product::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        $matchingDescription = fn (BelongsTo|BelongsToMany $field, array $values): mixed => filled($values['description'] ?? null)
            ? $field->scopeOptions(fn (Builder $query): Builder => $query->where('name', 'like', '%'.$values['description'].'%'))
            : null;

        return [
            Text::make('Name')->rules(['required']),
            Boolean::make('In Stock'),
            Select::make('Status')
                ->options(['draft' => 'Draft', 'live' => 'Live'])
                ->dependsOn('in_stock', fn (Select $field, array $values): mixed => filter_var($values['in_stock'], FILTER_VALIDATE_BOOLEAN)
                    ? null
                    : $field->options(['draft' => 'Draft'])->help('Products out of stock stay drafts.')),
            Textarea::make('Description'),
            BelongsTo::make('Category')->resource(CategoryResource::class)->dependsOn('description', $matchingDescription),
            BelongsToMany::make('Categories')->resource(CategoryResource::class)->dependsOn('description', $matchingDescription),
        ];
    }
}
