<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class GuideResource extends Resource
{
    public static function model(): string
    {
        return Guide::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string', 'max:255']),
            Repeater::make('FAQ', 'faq')
                ->fields([
                    Text::make('Question')->rules(['required', 'string', 'max:100']),
                    RichText::make('Answer'),
                    Boolean::make('Featured'),
                    Date::make('Published On'),
                    Select::make('Tags')->options(['new' => 'New', 'popular' => 'Popular'])->multiple(),
                ])
                ->itemLabel('question')
                ->maxItems(3)
                ->collapsed(),
            Repeater::make('Steps')
                ->fields([
                    Text::make('Name')->rules(['required', 'string']),
                    Number::make('Minutes')->min(0),
                ])
                ->minItems(1),
            Repeater::make('Tips')
                ->fields([Text::make('Text')->rules(['required', 'string'])])
                ->translatable(),
        ];
    }
}
