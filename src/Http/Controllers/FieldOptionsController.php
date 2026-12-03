<?php

namespace Sevak88\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Sevak88\Admin\Fields\ChoosesRelatedRecords;
use Sevak88\Admin\Fields\ChoosesScopedRecords;
use Sevak88\Admin\Fields\Field;
use Sevak88\Admin\Fields\MorphTo;
use Sevak88\Admin\Http\Controllers\Concerns\ListsRelatedOptions;
use Sevak88\Admin\Resource;
use Sevak88\Admin\Support\FieldDependencies;

class FieldOptionsController
{
    use ListsRelatedOptions;

    /**
     * Search the records a relationship field can choose from, one page at a time.
     *
     * A MorphTo field needs `type`, the URI key of one of its type resources.
     */
    public function __invoke(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof ChoosesRelatedRecords || $field instanceof MorphTo, 404);

        $adminResource->authorizeAbility('viewAny');

        $validated = $request->validate([
            ...$this->optionPageRules(),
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

        return $this->optionPage($related, $query, $validated['search'] ?? null);
    }
}
