<?php

namespace WebtopUs\Admin\Maps;

/**
 * Finds places from text, on the server, for the place search of Address and Location fields.
 *
 * A provider's `geocoder` names a built-in one or a class implementing this. The class
 * is made by the container, with the provider's config array as its `$config` argument.
 */
interface Geocoder
{
    /**
     * Places matching the text, best first, at most `$query->limit` of them.
     *
     * @return list<Place>
     *
     * @throws GeocodingFailed When the service cannot be asked or refuses.
     */
    public function search(string $text, PlaceQuery $query): array;

    /**
     * The place with an ID that search() gave, with its point, or null when the service does not know it.
     *
     * It is only asked for places search() returned without a point.
     *
     * @throws GeocodingFailed When the service cannot be asked or refuses.
     */
    public function find(string $id, PlaceQuery $query): ?Place;

    /**
     * Whether search() may run on every key typed. False shows a Search button instead.
     */
    public function searchesAsYouType(): bool;
}
