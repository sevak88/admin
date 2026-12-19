<?php

namespace WebtopUs\Admin\Maps\Geocoders;

use WebtopUs\Admin\Maps\Geocoder;
use WebtopUs\Admin\Maps\Place;
use WebtopUs\Admin\Maps\PlaceQuery;

/**
 * Nominatim, OpenStreetMap's own search. Its usage policy forbids searching as you type
 * and allows one request a second, so fields offer a Search button with it.
 */
class NominatimGeocoder implements Geocoder
{
    use CachesAnswers;

    private string $url;

    /**
     * @param  array<string, mixed>  $config  The provider's options. `url` is the Nominatim server.
     */
    public function __construct(array $config = [])
    {
        $this->url = $this->baseUrl($config['url'] ?? null, 'https://nominatim.openstreetmap.org');
    }

    public function search(string $text, PlaceQuery $query): array
    {
        $parameters = [
            'q' => $text,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'limit' => $query->limit,
            'accept-language' => $query->language,
        ];

        if ($query->countries !== []) {
            $parameters['countrycodes'] = implode(',', $query->countries);
        }

        $answer = $this->cachedJson("{$this->url}/search", $parameters);
        $places = [];

        foreach (is_array($answer) ? $answer : [] as $result) {
            $place = is_array($result) ? $this->place($result) : null;

            if ($place !== null) {
                $places[] = $place;
            }
        }

        return array_slice($places, 0, $query->limit);
    }

    /**
     * Every place Nominatim returns has its point, so there is nothing to complete.
     */
    public function find(string $id, PlaceQuery $query): ?Place
    {
        return null;
    }

    public function searchesAsYouType(): bool
    {
        return false;
    }

    /**
     * @param  array<array-key, mixed>  $result
     */
    private function place(array $result): ?Place
    {
        $address = is_array($result['address'] ?? null) ? $result['address'] : [];
        $text = fn (string $key): ?string => is_scalar($address[$key] ?? null) && trim((string) $address[$key]) !== '' ? trim((string) $address[$key]) : null;

        if (! is_numeric($result['lat'] ?? null) || ! is_numeric($result['lon'] ?? null) || ! is_string($result['display_name'] ?? null)) {
            return null;
        }

        return new Place(
            id: (string) ($result['osm_type'] ?? '').':'.(string) ($result['osm_id'] ?? $result['place_id'] ?? ''),
            label: $result['display_name'],
            lat: (float) $result['lat'],
            lng: (float) $result['lon'],
            parts: [
                'house_number' => $text('house_number'),
                'street' => $text('road') ?? $text('pedestrian') ?? $text('footway'),
                'city' => $text('city') ?? $text('town') ?? $text('village') ?? $text('hamlet') ?? $text('municipality'),
                'state' => $text('state') ?? $text('region'),
                'postcode' => $text('postcode'),
                'country' => $text('country'),
                'country_code' => $text('country_code'),
            ],
        );
    }
}
