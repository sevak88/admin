<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\ShowsMap;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * A point placed on a map, stored as latitude and longitude in two columns, or in one JSON column with json().
 *
 * The attribute is the latitude column, or the JSON column. The value is {lat, lng} or null.
 */
class Location extends Field
{
    use ShowsMap;

    private ?string $longitudeAttribute = null;

    private bool $isJson = false;

    private bool $hasSearch = false;

    public function component(): string
    {
        return 'location';
    }

    /**
     * Set the longitude column. The attribute is the latitude column.
     *
     * @throws InvalidArgumentException When it is the latitude column.
     */
    public function longitude(string $longitudeAttribute): static
    {
        if ($longitudeAttribute === $this->attribute) {
            throw new InvalidArgumentException("The [{$this->attribute}] location needs another column for its longitude.");
        }

        $this->longitudeAttribute = $longitudeAttribute;
        $this->isJson = false;

        return $this;
    }

    /**
     * Store the point in the attribute's column as {"lat": .., "lng": ..}, with an array cast or as JSON text.
     */
    public function json(): static
    {
        $this->isJson = true;
        $this->longitudeAttribute = null;

        return $this;
    }

    /**
     * Add a place search above the map, which moves the marker to the place chosen.
     */
    public function search(bool $hasSearch = true): static
    {
        $this->hasSearch = $hasSearch;

        return $this;
    }

    public function searchesPlaces(): bool
    {
        return $this->hasSearch;
    }

    public function meta(): array
    {
        return [
            'search' => $this->hasSearch,
            'as_you_type' => $this->hasSearch && $this->mapProvider()->geocoder()->searchesAsYouType(),
            'countries' => $this->countries,
            ...$this->mapMeta(),
        ];
    }

    /**
     * @throws LogicException When neither longitude() nor json() was called.
     */
    public function forResource(AdminResource $resource): static
    {
        $this->longitudeColumn();

        return $this;
    }

    public function writtenAttributes(): array
    {
        $longitude = $this->longitudeColumn();

        return $longitude === null ? [$this->attribute] : [$this->attribute, $longitude];
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function resolve(Model $record): ?array
    {
        return $this->readPoint($record, $this->attribute, $this->longitudeColumn());
    }

    public function fill(Model $record, mixed $value): void
    {
        $value = is_array($value) ? $value : [];

        $this->writePoint($record, $this->attribute, $this->longitudeColumn(), $value['lat'] ?? null, $value['lng'] ?? null);
    }

    /**
     * A required location needs both coordinates. Any other may be empty, but not half filled.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $isRequired = in_array('required', $this->rulesFor($context, $record), true);

        return [
            ...parent::validationRules($context, $record),
            ...$this->pointRules($this->attribute, $isRequired),
        ];
    }

    public function validationAttributes(): array
    {
        return [...parent::validationAttributes(), ...$this->pointAttributes($this->attribute)];
    }

    public function exportValue(Model $record): ?string
    {
        $point = $this->resolve($record);

        return $point === null ? null : "{$point['lat']}, {$point['lng']}";
    }

    /**
     * Two numbers have no order or text to search for a list.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    protected function typeRules(): array
    {
        return ['array:lat,lng'];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Two columns and the place search need a record and the field's own route.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * The longitude column, or null for a JSON column.
     *
     * @throws LogicException When neither longitude() nor json() was called.
     */
    private function longitudeColumn(): ?string
    {
        if ($this->isJson) {
            return null;
        }

        return $this->longitudeAttribute ?? throw new LogicException("The [{$this->attribute}] location needs its longitude column. Call longitude() on it, or json() to keep both in one column.");
    }
}
