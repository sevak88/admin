<?php

namespace WebtopUs\Admin\Fields\Concerns;

use ArrayObject;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use WebtopUs\Admin\Maps\MapProvider;
use WebtopUs\Admin\Maps\PlaceQuery;

/**
 * The map and place search of Address and Location fields, and the point they store in two columns or one JSON column.
 */
trait ShowsMap
{
    private ?string $providerName = null;

    /** @var list<string> */
    private array $countries = [];

    /** @var array{0: float, 1: float}|null */
    private ?array $center = null;

    private ?int $zoom = null;

    /**
     * Use another provider from `admin.maps.providers` than the one in `admin.maps.provider`.
     */
    public function provider(string $name): static
    {
        $this->providerName = $name;

        return $this;
    }

    /**
     * Suggest only places in these countries, as ISO 3166-1 alpha-2 codes such as `us`.
     *
     * @param  list<string>  $countries
     *
     * @throws InvalidArgumentException When a code is not two letters.
     */
    public function countries(array $countries): static
    {
        foreach ($countries as $country) {
            if (preg_match('/^[a-z]{2}$/Di', $country) !== 1) {
                throw new InvalidArgumentException("Countries are two-letter codes such as us, [{$country}] given.");
            }
        }

        $this->countries = array_values(array_unique(array_map(strtolower(...), $countries)));

        return $this;
    }

    /**
     * Where the map starts while no point is placed, instead of `admin.maps.center`.
     *
     * @throws InvalidArgumentException When the point is outside the globe.
     */
    public function center(float $lat, float $lng): static
    {
        if (abs($lat) > 90 || abs($lng) > 180) {
            throw new InvalidArgumentException("[{$lat}, {$lng}] is not a point on the globe.");
        }

        $this->center = [$lat, $lng];

        return $this;
    }

    /**
     * The zoom an empty map starts at, from 1 for the world to 20 for a building, instead of `admin.maps.zoom`.
     *
     * @throws InvalidArgumentException Outside 1 to 20.
     */
    public function zoom(int $zoom): static
    {
        if ($zoom < 1 || $zoom > 20) {
            throw new InvalidArgumentException("A map zoom is from 1 to 20, [{$zoom}] given.");
        }

        $this->zoom = $zoom;

        return $this;
    }

    public function mapProvider(): MapProvider
    {
        return MapProvider::named($this->providerName);
    }

    /**
     * What the place search of this field is limited to.
     */
    public function placeQuery(?string $session = null): PlaceQuery
    {
        return new PlaceQuery($this->countries, substr(app()->getLocale(), 0, 2), $session);
    }

    /**
     * The map's options for meta().
     *
     * @return array{map: array<string, mixed>, center: array{0: float, 1: float}, zoom: int}
     */
    protected function mapMeta(): array
    {
        $center = config('admin.maps.center');

        return [
            'map' => $this->mapProvider()->browserOptions(),
            'center' => $this->center ?? (is_array($center) && count($center) === 2 ? [(float) $center[0], (float) $center[1]] : [20.0, 0.0]),
            'zoom' => $this->zoom ?? max(1, min(20, (int) config('admin.maps.zoom', 2))),
        ];
    }

    /**
     * The stored point, from two columns, or one JSON column when the second is null.
     *
     * @return array{lat: float, lng: float}|null
     */
    protected function readPoint(Model $record, string $latitude, ?string $longitude): ?array
    {
        if ($longitude !== null) {
            $lat = $record->getAttribute($latitude);
            $lng = $record->getAttribute($longitude);
        } else {
            $stored = $record->getAttribute($latitude);
            $stored = match (true) {
                $stored instanceof Arrayable => $stored->toArray(),
                $stored instanceof ArrayObject => $stored->getArrayCopy(),
                is_string($stored) => json_decode($stored, true),
                default => $stored,
            };

            $lat = is_array($stored) ? ($stored['lat'] ?? null) : null;
            $lng = is_array($stored) ? ($stored['lng'] ?? null) : null;
        }

        return is_numeric($lat) && is_numeric($lng) ? ['lat' => round((float) $lat, 7), 'lng' => round((float) $lng, 7)] : null;
    }

    /**
     * Store a point, or empty the columns when either coordinate is missing.
     *
     * A JSON column without an array cast gets JSON text, and one with a cast gets the array.
     */
    protected function writePoint(Model $record, string $latitude, ?string $longitude, mixed $lat, mixed $lng): void
    {
        $point = is_numeric($lat) && is_numeric($lng) ? ['lat' => round((float) $lat, 7), 'lng' => round((float) $lng, 7)] : null;

        if ($longitude !== null) {
            $record->setAttribute($latitude, $point['lat'] ?? null);
            $record->setAttribute($longitude, $point['lng'] ?? null);

            return;
        }

        $record->setAttribute($latitude, $point === null || $record->hasCast($latitude) ? $point : json_encode($point));
    }

    /**
     * Rules for the point at `{$path}.lat` and `{$path}.lng`: both or neither, or both when required.
     *
     * @return array<string, list<string>>
     */
    protected function pointRules(string $path, bool $isRequired): array
    {
        $presence = fn (string $other): string => $isRequired ? 'required' : "required_with:{$path}.{$other}";

        return [
            "{$path}.lat" => ['bail', 'nullable', $presence('lng'), 'numeric', 'between:-90,90'],
            "{$path}.lng" => ['bail', 'nullable', $presence('lat'), 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function pointAttributes(string $path): array
    {
        return [
            "{$path}.lat" => __('admin::ui.location_latitude_of', ['field' => $this->label]),
            "{$path}.lng" => __('admin::ui.location_longitude_of', ['field' => $this->label]),
        ];
    }
}
