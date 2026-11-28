<?php

namespace Sevak88\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Sevak88\Admin\Fields\ChoosesRelatedRecords;
use Sevak88\Admin\Fields\ChoosesScopedRecords;
use Sevak88\Admin\Fields\Field;
use Sevak88\Admin\Fields\MorphTo;
use Sevak88\Admin\Resource;
use Sevak88\Admin\Support\FieldDependencies;

class FieldOptionsController
{
    private const PER_PAGE = 25;

    /**
     * Search the records a relationship field can choose from, one page at a time.
     *
     * Pages have no total, so scrolling never runs a count on a large table.
     * A MorphTo field needs `type`, the URI key of one of its type resources.
     */
    public function __invoke(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof ChoosesRelatedRecords || $field instanceof MorphTo, 404);

        $adminResource->authorizeAbility('viewAny');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'type' => $field instanceof MorphTo ? ['required', 'string', Rule::in(array_keys($field->typeResources()))] : ['prohibited'],
            'depends' => $field->dependencies() !== [] ? ['nullable', 'string', 'max:10000', 'json'] : ['prohibited'],
        ]);

        // The values on the form of the fields this one depends on, so its dependsOn() callbacks can narrow the options.
        if ($field->dependencies() !== []) {
            $submitted = json_decode($validated['depends'] ?? '{}', true);
            $submitted = is_array($submitted) ? $submitted : [];

            FieldDependencies::apply([$field], $adminResource->flatFields(), fn (Field $source): mixed => $submitted[$source->attribute] ?? null);
        }

        $related = $field instanceof MorphTo ? $field->resourceFor($validated['type']) : $field->relatedResource();

        abort_if($related === null, 404);

        $related->authorizeAbility('viewAny');

        $query = $field instanceof ChoosesScopedRecords ? $field->optionsQuery() : $related->query();

        if (filled($validated['search'] ?? null)) {
            $related->applySearch($query, $validated['search']);
        }

        $records = $related->applySort($query, null, 'desc')->simplePaginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(
                fn (Model $record): array => ['id' => $record->getKey(), 'title' => $related->title($record)],
                $records->items(),
            ),
            'meta' => ['has_more' => $records->hasMorePages()],
        ]);
    }
}
