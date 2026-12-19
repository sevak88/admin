<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\ShowsMap;
use WebtopUs\Admin\Maps\Place;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * An address typed with suggestions from the map provider, with its point and parts stored in other columns when asked.
 *
 * The attribute holds the text. The value is {address, lat, lng, parts}, with lat and lng
 * only with coordinates() and parts only with parts(), or null when nothing is stored.
 */
class Address extends Field
{
    use ShowsMap;

    public const int MAX_LENGTH = 255;

    private bool $hasAutocomplete = true;

    private ?string $latitudeAttribute = null;

    private ?string $longitudeAttribute = null;

    /** @var array<string, string> Columns by part. */
    private array $partColumns = [];

    public function component(): string
    {
        return 'address';
    }

    /**
     * Suggest places while typing, or with a Search button when the geocoder forbids that. On by default.
     */
    public function autocomplete(bool $hasAutocomplete = true): static
    {
        $this->hasAutocomplete = $hasAutocomplete;

        return $this;
    }

    /**
     * Store the point in two columns, or in one JSON column when only one is named, and show it on a map.
     *
     * @throws InvalidArgumentException When a column is the address column, or both are the same.
     */
    public function coordinates(string $latitude, ?string $longitude = null): static
    {
        if (in_array($this->attribute, [$latitude, $longitude], true) || $latitude === $longitude) {
            throw new InvalidArgumentException("The [{$this->attribute}] address needs columns of their own for its coordinates.");
        }

        $this->latitudeAttribute = $latitude;
        $this->longitudeAttribute = $longitude;

        return $this;
    }

    /**
     * Store parts of a chosen place in columns, as part => column, such as ['city' => 'city', 'postcode' => 'zip'].
     *
     * @param  array<string, string>  $columns
     *
     * @throws InvalidArgumentException For a part not in Place::PARTS.
     */
    public function parts(array $columns): static
    {
        foreach ($columns as $part => $column) {
            if (! in_array($part, Place::PARTS, true)) {
                throw new InvalidArgumentException("[{$part}] is not an address part. Use: ".implode(', ', Place::PARTS).'.');
            }

            if ($column === '') {
                throw new InvalidArgumentException("The [{$part}] address part needs a column name.");
            }
        }

        $this->partColumns = $columns;

        return $this;
    }

    public function hasCoordinates(): bool
    {
        return $this->latitudeAttribute !== null;
    }

    /**
     * Whether the form searches places, so the place routes answer for it.
     */
    public function searchesPlaces(): bool
    {
        return $this->hasAutocomplete;
    }

    /**
     * @return list<string>
     */
    public function partNames(): array
    {
        return array_keys($this->partColumns);
    }

    public function meta(): array
    {
        return [
            'autocomplete' => $this->hasAutocomplete,
            'as_you_type' => $this->hasAutocomplete && $this->mapProvider()->geocoder()->searchesAsYouType(),
            'coordinates' => $this->hasCoordinates(),
            'parts' => $this->partNames(),
            'countries' => $this->countries,
            ...$this->mapMeta(),
        ];
    }

    /**
     * @throws LogicException When two of its columns are the same.
     */
    public function forResource(AdminResource $resource): static
    {
        $columns = $this->writtenAttributes();

        if (count($columns) !== count(array_unique($columns))) {
            throw new LogicException("The [{$this->attribute}] address writes one column twice. Give each part and coordinate its own column.");
        }

        return $this;
    }

    public function writtenAttributes(): array
    {
        return array_values(array_filter([
            $this->attribute,
            $this->latitudeAttribute,
            $this->longitudeAttribute,
            ...array_values($this->partColumns),
        ], fn (?string $column): bool => $column !== null));
    }

    /**
     * @return array{address: string|null, lat?: float|null, lng?: float|null, parts?: array<string, string|null>}|null
     */
    public function resolve(Model $record): ?array
    {
        $address = $record->getAttribute($this->attribute);
        $value = ['address' => is_scalar($address) && (string) $address !== '' ? (string) $address : null];
        $isEmpty = $value['address'] === null;

        if ($this->latitudeAttribute !== null) {
            $point = $this->readPoint($record, $this->latitudeAttribute, $this->longitudeAttribute);
            $value['lat'] = $point['lat'] ?? null;
            $value['lng'] = $point['lng'] ?? null;
            $isEmpty = $isEmpty && $point === null;
        }

        if ($this->partColumns !== []) {
            $value['parts'] = [];

            foreach ($this->partColumns as $part => $column) {
                $partValue = $record->getAttribute($column);
                $value['parts'][$part] = is_scalar($partValue) && (string) $partValue !== '' ? (string) $partValue : null;
                $isEmpty = $isEmpty && $value['parts'][$part] === null;
            }
        }

        return $isEmpty ? null : $value;
    }

    public function fill(Model $record, mixed $value): void
    {
        $value = is_array($value) ? $value : [];
        $address = is_string($value['address'] ?? null) ? trim($value['address']) : '';

        $record->setAttribute($this->attribute, $address === '' ? null : $address);

        if ($this->latitudeAttribute !== null) {
            $this->writePoint($record, $this->latitudeAttribute, $this->longitudeAttribute, $value['lat'] ?? null, $value['lng'] ?? null);
        }

        $parts = is_array($value['parts'] ?? null) ? $value['parts'] : [];

        foreach ($this->partColumns as $part => $column) {
            $partValue = is_string($parts[$part] ?? null) ? trim($parts[$part]) : '';
            $record->setAttribute($column, $partValue === '' ? null : $partValue);
        }
    }

    /**
     * The host's rules apply to the text. A required address needs the text, never the point.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $rules = $this->rulesFor($context, $record);
        $isRequired = in_array('required', $rules, true);
        $path = $this->attribute;
        $keys = ['address', ...($this->hasCoordinates() ? ['lat', 'lng'] : []), ...($this->partColumns === [] ? [] : ['parts'])];

        $validationRules = [
            $path => [$isRequired ? 'required' : 'nullable', 'array:'.implode(',', $keys)],
            "{$path}.address" => [
                $isRequired ? 'required' : 'nullable', 'string', 'max:'.self::MAX_LENGTH,
                ...array_values(array_filter($rules, fn (mixed $rule): bool => $rule !== 'required' && $rule !== 'nullable')),
            ],
        ];

        if ($this->hasCoordinates()) {
            $validationRules = [...$validationRules, ...$this->pointRules($path, false)];
        }

        if ($this->partColumns !== []) {
            $validationRules["{$path}.parts"] = ['nullable', 'array:'.implode(',', $this->partNames())];
            $validationRules["{$path}.parts.*"] = ['nullable', 'string', 'max:255'];
        }

        return $validationRules;
    }

    public function validationAttributes(): array
    {
        return [
            ...parent::validationAttributes(),
            "{$this->attribute}.address" => $this->label,
            ...($this->hasCoordinates() ? $this->pointAttributes($this->attribute) : []),
        ];
    }

    public function exportValue(Model $record): ?string
    {
        return $this->resolve($record)['address'] ?? null;
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * The place search needs the field's own route, and the point and parts need columns of a real record.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    public function supportsInlineEditing(): bool
    {
        return false;
    }
}
