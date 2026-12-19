<?php

namespace WebtopUs\Admin\Maps\Geocoders;

use WebtopUs\Admin\Maps\Geocoder;
use WebtopUs\Admin\Maps\Place;
use WebtopUs\Admin\Maps\PlaceQuery;

/**
 * Photon, by komoot, which searches OpenStreetMap data as you type. Its public server is at photon.komoot.io.
 */
class PhotonGeocoder implements Geocoder
{
    use CachesAnswers;

    /** Languages Photon's public server can answer in. Others get the names used locally. */
    public const array LANGUAGES = ['en', 'de', 'fr', 'it'];

    /** Countries that write the house number before the street. */
    private const array NUMBER_FIRST = ['US', 'CA', 'GB', 'IE', 'AU', 'NZ', 'FR', 'LU', 'IL', 'PH', 'SG', 'MY', 'ZA'];

    private string $url;

    /**
     * @param  array<string, mixed>  $config  The provider's options. `url` is the Photon server.
     */
    public function __construct(array $config = [])
    {
        $this->url = $this->baseUrl($config['url'] ?? null, 'https://photon.komoot.io');
    }

    /**
     * Photon cannot limit a search to countries, so more places are asked for and the rest dropped.
     */
    public function search(string $text, PlaceQuery $query): array
    {
        $parameters = ['q' => $text, 'limit' => $query->countries === [] ? $query->limit : $query->limit * 4];

        if (in_array($query->language, self::LANGUAGES, true)) {
            $parameters['lang'] = $query->language;
        }

        $answer = $this->cachedJson("{$this->url}/api", $parameters);
        $features = is_array($answer) && is_array($answer['features'] ?? null) ? $answer['features'] : [];
        $places = [];

        foreach ($features as $feature) {
            $place = is_array($feature) ? $this->place($feature) : null;

            if ($place === null || ($query->countries !== [] && ! in_array(strtolower((string) $place->parts['country_code']), $query->countries, true))) {
                continue;
            }

            $places[] = $place;
        }

        return array_slice($places, 0, $query->limit);
    }

    /**
     * Every place Photon returns has its point, so there is nothing to complete.
     */
    public function find(string $id, PlaceQuery $query): ?Place
    {
        return null;
    }

    public function searchesAsYouType(): bool
    {
        return true;
    }

    /**
     * @param  array<array-key, mixed>  $feature
     */
    private function place(array $feature): ?Place
    {
        $coordinates = $feature['geometry']['coordinates'] ?? null;
        $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];

        if (! is_array($coordinates) || ! is_numeric($coordinates[0] ?? null) || ! is_numeric($coordinates[1] ?? null)) {
            return null;
        }

        $text = fn (string $key): ?string => is_scalar($properties[$key] ?? null) && trim((string) $properties[$key]) !== '' ? trim((string) $properties[$key]) : null;
        $countryCode = strtoupper((string) $text('countrycode'));
        $street = $text('street');
        $number = $text('housenumber');
        $name = $text('name');
        $city = $text('city') ?? $text('town') ?? $text('village') ?? (in_array($text('type'), ['city', 'town', 'village', 'locality'], true) ? $name : $text('district'));

        $streetLine = $street === null ? null : trim(in_array($countryCode, self::NUMBER_FIRST, true) ? "{$number} {$street}" : "{$street} {$number}");
        $cityLine = trim(implode(' ', array_filter([$text('postcode'), $city])));
        $lines = array_values(array_unique(array_filter([
            $name !== $street ? $name : null,
            $streetLine,
            $cityLine === '' ? null : $cityLine,
            $text('state') !== $city ? $text('state') : null,
            $text('country'),
        ])));

        if ($lines === []) {
            return null;
        }

        return new Place(
            id: ($text('osm_type') ?? '').($text('osm_id') ?? implode(',', $coordinates)),
            label: implode(', ', $lines),
            lat: (float) $coordinates[1],
            lng: (float) $coordinates[0],
            parts: [
                'house_number' => $number,
                'street' => $street,
                'city' => $city,
                'state' => $text('state'),
                'postcode' => $text('postcode'),
                'country' => $text('country'),
                'country_code' => $countryCode,
            ],
        );
    }
}
