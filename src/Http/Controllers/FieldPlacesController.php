<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use WebtopUs\Admin\Fields\Address;
use WebtopUs\Admin\Fields\Location;
use WebtopUs\Admin\Http\Controllers\Concerns\AuthorizesFieldWrites;
use WebtopUs\Admin\Maps\GeocodingFailed;
use WebtopUs\Admin\Maps\Place;
use WebtopUs\Admin\Resource;

class FieldPlacesController
{
    use AuthorizesFieldWrites;

    /** Google's session tokens and the UUIDs the browser makes. */
    private const string SESSION_RULE = 'regex:/^[A-Za-z0-9-]{1,64}$/';

    /**
     * Places matching the text, for the place search of an Address or a Location field.
     */
    public function search(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $this->searchingField($request, $adminResource, $attribute);

        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:255'],
            'session' => ['nullable', 'string', self::SESSION_RULE],
        ]);

        $places = $this->ask(fn (): array => $field->mapProvider()->geocoder()->search(
            trim((string) $validated['q']),
            $field->placeQuery($validated['session'] ?? null),
        ));

        return response()->json([
            'data' => array_map(fn (Place $place): array => $place->toArray($this->partsFor($field)), $places),
        ]);
    }

    /**
     * The chosen place with its point and parts, for a suggestion that came without them.
     */
    public function find(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $this->searchingField($request, $adminResource, $attribute);

        $validated = $request->validate([
            'id' => ['required', 'string', 'max:512'],
            'session' => ['nullable', 'string', self::SESSION_RULE],
        ]);

        $place = $this->ask(fn (): ?Place => $field->mapProvider()->geocoder()->find(
            (string) $validated['id'],
            $field->placeQuery($validated['session'] ?? null),
        ));

        abort_if($place === null, 404);

        return response()->json(['data' => $place->toArray($this->partsFor($field))]);
    }

    /**
     * Only admins who may write the field can spend the provider's quota.
     */
    private function searchingField(Request $request, Resource $adminResource, string $attribute): Address|Location
    {
        $field = $adminResource->field($attribute);

        abort_unless(($field instanceof Address || $field instanceof Location) && $field->searchesPlaces(), 404);

        $this->authorizeFieldWrite($request, $adminResource, $field);

        return $field;
    }

    /**
     * @return list<string>
     */
    private function partsFor(Address|Location $field): array
    {
        return $field instanceof Address ? $field->partNames() : [];
    }

    /**
     * Run a geocoder request. A failure is logged and answered with 502, without its message, which can hold a key.
     *
     * @template TAnswer
     *
     * @param  callable(): TAnswer  $request
     * @return TAnswer
     */
    private function ask(callable $request): mixed
    {
        try {
            return $request();
        } catch (GeocodingFailed $exception) {
            Log::warning('An admin place search failed.', ['error' => $exception->getMessage()]);

            abort(response()->json(['message' => __('admin::ui.place_search_failed')], 502));
        }
    }
}
