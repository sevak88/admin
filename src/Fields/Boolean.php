<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;

class Boolean extends Field
{
    protected mixed $defaultValue = false;

    public function component(): string
    {
        return 'boolean';
    }

    public function resolve(Model $record): bool
    {
        return (bool) parent::resolve($record);
    }

    public function fill(Model $record, mixed $value): void
    {
        parent::fill($record, (bool) $value);
    }

    protected function typeRules(): array
    {
        return ['boolean'];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    public function exportValue(Model $record): string
    {
        return __($this->resolve($record) ? 'admin::ui.yes' : 'admin::ui.no');
    }
}
