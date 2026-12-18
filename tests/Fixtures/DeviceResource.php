<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\Computed;
use WebtopUs\Admin\Fields\Hidden;
use WebtopUs\Admin\Fields\KeyValue;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Phone;
use WebtopUs\Admin\Fields\Tags;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class DeviceResource extends Resource
{
    public static function model(): string
    {
        return Device::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->prefix('#')->rules(['required']),
            Number::make('Weight')->suffix(' kg'),
            Phone::make('Support Phone'),
            Hidden::make('Source')->default('admin')->rules(['in:admin,import']),
            Tags::make('Labels')->suggestions(['new', 'sale'])->maxTags(3)->tagRules(['alpha_dash']),
            Tags::make('Notes'),
            KeyValue::make('Settings')->keyLabel('Option')->maxRows(3)->default(['mode' => 'auto']),
            KeyValue::make('Headers'),
            Computed::make('Summary')->using(fn (Device $device): string => "{$device->getAttribute('name')} in {$device->category?->getAttribute('name')}")->with('category'),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
