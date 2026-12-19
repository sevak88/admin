<?php

namespace WebtopUs\Admin\Maps;

/**
 * A place a geocoder found: an address with its point, when the geocoder gives one, and its parts.
 */
final readonly class Place
{
    /** The parts of an address that Address::parts() can store in columns of their own. */
    public const array PARTS = ['house_number', 'street', 'city', 'state', 'postcode', 'country', 'country_code'];

    /** @var array<string, string|null> Every part in PARTS, as text or null. */
    public array $parts;

    /**
     * @param  array<string, mixed>  $parts  Parts by name. Unknown names are dropped, and empty values become null.
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?float $lat = null,
        public ?float $lng = null,
        array $parts = [],
    ) {
        $known = [];

        foreach (self::PARTS as $part) {
            $value = $parts[$part] ?? null;
            $value = is_scalar($value) ? trim((string) $value) : '';
            $known[$part] = $value === '' ? null : ($part === 'country_code' ? strtoupper($value) : $value);
        }

        $this->parts = $known;
    }

    /**
     * Whether the point is known, so choosing the place needs no second request.
     */
    public function hasPoint(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /**
     * The place as the API sends it, with only the given parts.
     *
     * @param  list<string>  $parts
     * @return array{id: string, label: string, lat: float|null, lng: float|null, parts: array<string, string|null>}
     */
    public function toArray(array $parts = self::PARTS): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'parts' => array_intersect_key($this->parts, array_flip($parts)),
        ];
    }
}
