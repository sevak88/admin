<?php

namespace WebtopUs\Admin\Maps\Geocoders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use WebtopUs\Admin\Maps\Geocoder;
use WebtopUs\Admin\Maps\GeocodingFailed;
use WebtopUs\Admin\Maps\Place;
use WebtopUs\Admin\Maps\PlaceQuery;

/**
 * Google's Places API (New): autocomplete while typing, then the chosen place's details in the same session.
 *
 * Answers are never cached, because Google's terms forbid keeping its content beyond place IDs.
 */
class GoogleGeocoder implements Geocoder
{
    public const string URL = 'https://places.googleapis.com/v1';

    /** Google takes at most 15 region codes in one autocomplete request. */
    public const int MAX_REGIONS = 15;

    private const string DETAILS_FIELDS = 'id,formattedAddress,location,addressComponents';

    /** Address component types for each part, the first one found winning. */
    private const array COMPONENTS = [
        'house_number' => ['street_number'],
        'street' => ['route'],
        'city' => ['locality', 'postal_town', 'sublocality', 'administrative_area_level_3'],
        'state' => ['administrative_area_level_1'],
        'postcode' => ['postal_code'],
        'country' => ['country'],
    ];

    private string $key;

    /**
     * @param  array<string, mixed>  $config  The provider's options. `key` is the server key, which never reaches the browser.
     */
    public function __construct(array $config = [])
    {
        $this->key = is_string($config['key'] ?? null) ? $config['key'] : '';
    }

    public function search(string $text, PlaceQuery $query): array
    {
        $body = array_filter([
            'input' => $text,
            'languageCode' => $query->language,
            'sessionToken' => $query->session,
            'includedRegionCodes' => array_slice($query->countries, 0, self::MAX_REGIONS),
        ], fn (mixed $value): bool => $value !== null && $value !== []);

        $answer = $this->send(fn (PendingRequest $request): Response => $request->post(self::URL.'/places:autocomplete', $body));
        $suggestions = is_array($answer['suggestions'] ?? null) ? $answer['suggestions'] : [];
        $places = [];

        foreach ($suggestions as $suggestion) {
            $prediction = is_array($suggestion) ? ($suggestion['placePrediction'] ?? null) : null;
            $id = is_array($prediction) ? ($prediction['placeId'] ?? null) : null;
            $label = is_array($prediction) ? ($prediction['text']['text'] ?? null) : null;

            if (is_string($id) && is_string($label)) {
                $places[] = new Place($id, $label);
            }
        }

        return array_slice($places, 0, $query->limit);
    }

    public function find(string $id, PlaceQuery $query): ?Place
    {
        $parameters = array_filter(['languageCode' => $query->language, 'sessionToken' => $query->session]);

        $answer = $this->send(
            fn (PendingRequest $request): Response => $request->withHeaders(['X-Goog-FieldMask' => self::DETAILS_FIELDS])->get(self::URL.'/places/'.rawurlencode($id), $parameters),
            notFoundIsNull: true,
        );

        $location = $answer['location'] ?? null;

        if (! is_array($location) || ! is_numeric($location['latitude'] ?? null) || ! is_numeric($location['longitude'] ?? null)) {
            return null;
        }

        return new Place(
            id: is_string($answer['id'] ?? null) ? $answer['id'] : $id,
            label: is_string($answer['formattedAddress'] ?? null) ? $answer['formattedAddress'] : '',
            lat: (float) $location['latitude'],
            lng: (float) $location['longitude'],
            parts: $this->parts(is_array($answer['addressComponents'] ?? null) ? $answer['addressComponents'] : []),
        );
    }

    public function searchesAsYouType(): bool
    {
        return true;
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<array-key, mixed>
     *
     * @throws GeocodingFailed
     */
    private function send(callable $call, bool $notFoundIsNull = false): array
    {
        if ($this->key === '') {
            throw new GeocodingFailed('The google map provider has no key. Set ADMIN_GOOGLE_MAPS_KEY.');
        }

        try {
            $response = $call(Http::acceptJson()->withHeaders(['X-Goog-Api-Key' => $this->key])->connectTimeout(3)->timeout(6));
        } catch (ConnectionException $exception) {
            throw new GeocodingFailed("Google Places could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if ($notFoundIsNull && $response->status() === 404) {
            return [];
        }

        if (! $response->successful()) {
            $message = $response->json('error.message');

            throw new GeocodingFailed('Google Places answered '.$response->status().(is_string($message) ? ": {$message}" : '.'));
        }

        $answer = $response->json();

        return is_array($answer) ? $answer : [];
    }

    /**
     * @param  array<array-key, mixed>  $components
     * @return array<string, string|null>
     */
    private function parts(array $components): array
    {
        $parts = [];

        foreach (self::COMPONENTS as $part => $types) {
            foreach ($types as $type) {
                foreach ($components as $component) {
                    if (is_array($component) && in_array($type, (array) ($component['types'] ?? []), true) && is_string($component['longText'] ?? null)) {
                        $parts[$part] ??= $component['longText'];

                        if ($part === 'country' && is_string($component['shortText'] ?? null)) {
                            $parts['country_code'] ??= $component['shortText'];
                        }
                    }
                }
            }
        }

        return $parts;
    }
}
