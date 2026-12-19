<?php

namespace WebtopUs\Admin\Maps\Geocoders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use WebtopUs\Admin\Maps\GeocodingFailed;

/**
 * Requests to OpenStreetMap services, whose usage policies ask clients to name themselves and to cache what they get.
 */
trait CachesAnswers
{
    /**
     * The JSON answer of a GET request, from the cache for a day after the first success.
     *
     * @param  array<string, scalar>  $query
     *
     * @throws GeocodingFailed
     */
    private function cachedJson(string $url, array $query): mixed
    {
        $cacheKey = 'admin.places.'.hash('sha256', $url.'?'.http_build_query($query));
        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()
                ->withUserAgent('webtop-us/admin (+'.config('app.url').')')
                ->connectTimeout(3)
                ->timeout(6)
                ->get($url, $query);
        } catch (ConnectionException $exception) {
            throw new GeocodingFailed("{$url} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if (! $response->successful()) {
            throw new GeocodingFailed("{$url} answered {$response->status()}.");
        }

        $answer = $response->json();

        Cache::put($cacheKey, $answer, 86_400);

        return $answer;
    }

    private function baseUrl(mixed $configured, string $default): string
    {
        return rtrim(is_string($configured) && $configured !== '' ? $configured : $default, '/');
    }
}
