<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Http\Controllers\Concerns\AuthorizesFieldWrites;
use WebtopUs\Admin\Resource;

class FieldSlugController
{
    use AuthorizesFieldWrites;

    /**
     * Turn text into a slug the way the server does, so the form matches Str::slug() for every language.
     *
     * A unique slug field gets a free slug, such as `my-title-2`, ignoring the record being edited.
     */
    public function __invoke(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof Slug, 404);

        [, $record] = $this->authorizeFieldWrite($request, $adminResource, $field);

        $validated = $request->validate(['text' => ['nullable', 'string', 'max:1000']]);

        return response()->json([
            'data' => ['slug' => $field->generate((string) ($validated['text'] ?? ''), $record)],
        ]);
    }
}
