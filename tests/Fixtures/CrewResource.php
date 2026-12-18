<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\HasManyThrough;
use WebtopUs\Admin\Fields\HasOneThrough;
use WebtopUs\Admin\Fields\MorphOne;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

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
