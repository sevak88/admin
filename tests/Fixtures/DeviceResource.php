<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Fields\Computed;
use Sevak88\Admin\Fields\Hidden;
use Sevak88\Admin\Fields\KeyValue;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Phone;
use Sevak88\Admin\Fields\Tags;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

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
