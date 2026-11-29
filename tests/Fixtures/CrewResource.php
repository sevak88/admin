<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Fields\BelongsToMany;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Date;
use Sevak88\Admin\Fields\HasManyThrough;
use Sevak88\Admin\Fields\HasOneThrough;
use Sevak88\Admin\Fields\MorphOne;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class CrewResource extends Resource
{
    public static function model(): string
    {
        return Crew::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            BelongsToMany::make('Categories')->resource(CategoryResource::class)->rules(['max:3'])->pivotFields([
                Number::make('Quantity')->min(1)->default(1)->rules(['required']),
                Select::make('Role')->options(['lead' => 'Lead', 'helper' => 'Helper']),
                Select::make('Days')->options(['mon' => 'Monday', 'tue' => 'Tuesday'])->multiple(),
                Date::make('Since'),
                Boolean::make('Lead', 'is_lead'),
            ]),
            BelongsToMany::make('Cast categories', 'castCategories')->resource(CategoryResource::class)->pivotFields([
                Select::make('Days')->options(['mon' => 'Monday', 'tue' => 'Tuesday'])->multiple(),
                Date::make('Since'),
                Boolean::make('Lead', 'is_lead'),
            ]),
            BelongsToMany::make('Labels')->resource(CategoryResource::class),
            BelongsToMany::make('Labelled')->resource(CategoryResource::class),
            MorphOne::make('Comment')->resource(CrewCommentResource::class),
            HasManyThrough::make('Crates')->resource(CrateResource::class)->perPage(2),
            HasOneThrough::make('Crate')->resource(CrateResource::class),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
