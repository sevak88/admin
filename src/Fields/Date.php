<?php

namespace WebtopUs\Admin\Fields;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date as DateFactory;

class Date extends Field
{
    public function component(): string
    {
        return 'date';
    }

    /**
     * Send the format the browser's date input expects.
     */
    public function resolve(Model $record): ?string
    {
        $value = parent::resolve($record);

        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? $value : DateFactory::parse($value);

        return $date->format($this->inputFormat());
    }

    public function fill(Model $record, mixed $value): void
    {
        parent::fill($record, $value === null ? null : DateFactory::parse($value)->format($this->storageFormat()));
    }

    protected function typeRules(): array
    {
        return ['date'];
    }

    protected function inputFormat(): string
    {
        return 'Y-m-d';
    }

    protected function storageFormat(): string
    {
        return 'Y-m-d';
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }
}
