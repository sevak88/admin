<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Http\Controllers\Concerns\AuthorizesFieldWrites;
use WebtopUs\Admin\Resource;

class FieldRefreshController
{
    use AuthorizesFieldWrites;

    /**
     * Get a field's definition as its `dependsOn()` callbacks change it for the values on the form.
     *
     * Values of the fields it depends on are read as a save reads them: from
     * `values` when the field is writable on that form, and otherwise from the
     * stored record or the starting value. Nothing is written.
     */
    public function __invoke(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_if($field === null || $field->dependencies() === [], 404);

        [$context, $record] = $this->authorizeFieldWrite($request, $adminResource, $field);

        $validated = $request->validate(['values' => ['present', 'array']]);

        $adminResource->applyDependencies([$field], $context, $validated['values'], $record);

        return response()->json(['data' => $field->toDefinition()]);
    }
}
