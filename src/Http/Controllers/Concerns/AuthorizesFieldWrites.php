<?php

namespace WebtopUs\Admin\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

trait AuthorizesFieldWrites
{
    /**
     * Require the ability of the form the field belongs to: update when a record key is sent, create otherwise.
     *
     * @return array{0: FieldContext, 1: Model|null}
     */
    protected function authorizeFieldWrite(Request $request, Resource $resource, Field $field): array
    {
        $request->validate(['record' => ['nullable', 'string', 'max:255']]);

        $record = null;
        $context = FieldContext::Create;

        if ($request->filled('record')) {
            $record = $resource->query()
                ->where($resource::newModel()->getRouteKeyName(), $request->string('record')->toString())
                ->firstOrFail();

            $resource->authorize(RecordAction::Update, $record);
            $context = FieldContext::Update;
        } else {
            $resource->authorize(RecordAction::Create);
        }

        abort_unless($field->isWritableOn($context), 403);

        return [$context, $record];
    }
}
