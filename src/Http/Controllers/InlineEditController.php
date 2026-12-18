<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class InlineEditController
{
    /**
     * Get the current value of one inline-editable column, as the edit form would read it.
     */
    public function show(Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): JsonResponse
    {
        $field = $this->editableField($adminResource, $adminRecord, $attribute);

        $label = $field->resolveLabel($adminRecord);

        return response()->json([
            'data' => [
                'value' => $field->resolve($adminRecord),
                'label' => is_array($label) ? (object) $label : $label,
            ],
        ]);
    }

    /**
     * Validate and save one column's value, leaving every other attribute unchanged.
     *
     * Only this field's rules run, because the request sends one value, not the whole form.
     */
    public function update(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): RecordResource
    {
        $field = $this->editableField($adminResource, $adminRecord, $attribute);

        $rules = $field->validationRules(FieldContext::Update, $adminRecord);
        $rules[$field->attribute] = ['present', ...$rules[$field->attribute] ?? []];

        $validated = $request->validate($rules, [], $field->validationAttributes());

        $before = AuditRecorder::snapshot($adminResource, $adminRecord);

        $field->fill($adminRecord, $validated[$field->attribute] ?? null);
        $adminResource->placeInOrder($adminRecord);
        $adminRecord->save();
        $field->afterSave($adminRecord);
        $adminRecord->refresh();

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::Updated, $before, AuditRecorder::snapshot($adminResource, $adminRecord), meta: ['inline' => $field->attribute]);

        return new RecordResource(
            $adminRecord->load($adminResource->relationshipsFor(FieldContext::Index)),
            $adminResource,
            FieldContext::Index,
        );
    }

    private function editableField(Resource $adminResource, Model $adminRecord, string $attribute): Field
    {
        $field = $adminResource->inlineEditField($attribute);

        if ($field === null) {
            abort(404);
        }

        $adminResource->authorize(RecordAction::Update, $adminRecord);

        // A value its condition hides for this record is not on the form, so the list offers no editor.
        if (in_array($field->attribute, $adminResource->hiddenAttributesFor($adminRecord), true)) {
            abort(404);
        }

        return $field;
    }
}
