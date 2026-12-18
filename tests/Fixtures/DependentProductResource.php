<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Resource;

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
