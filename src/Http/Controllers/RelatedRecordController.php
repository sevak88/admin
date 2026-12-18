<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\HasOne;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class RelatedRecordController
{
    private const OPTIONS_PER_PAGE = 25;

    /**
     * List one record's related records for a HasMany field, in the related resource's list shape.
     *
     * It reads through the related resource's query, so its scoping applies.
     */
    public function index(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): AnonymousResourceCollection
    {
        $field = $this->authorizedField($adminResource, $adminRecord, $attribute);
        $related = $field->relatedResource();

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $field->relatedQuery($adminRecord)->with($related->relationshipsFor(FieldContext::Index));

        if (filled($validated['search'] ?? null)) {
            $related->applySearch($query, $validated['search']);
        }

        $records = $related->applySort($query, null, 'desc')
            ->paginate($field->relatedPerPage())
            ->withQueryString()
            ->through(fn (Model $record): RecordResource => new RecordResource($record, $related, FieldContext::Index));

        return RecordResource::collection($records);
    }

    /**
     * Get one record's related record for a HasOne field, in the related resource's detail shape, or null.
     *
     * `meta.exists` is true when the parent has a related record, even one the
     * admin cannot see, so the frontend offers Create only when there is none.
     */
    public function one(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof HasOne && $field->isVisibleOn(FieldContext::Detail), 404);

        $adminResource->authorize(RecordAction::View, $adminRecord);
        $field->relatedResource()->authorizeAbility('viewAny');

        $related = $field->relatedResource();
        $record = $field->relatedRecord($adminRecord);
        $isVisible = $record !== null && $related->allows(RecordAction::View, $record);

        return response()->json([
            'data' => $isVisible
                ? (new RecordResource($record->load($related->relationshipsFor(FieldContext::Detail)), $related, FieldContext::Detail))->resolve($request)
                : null,
            'meta' => ['exists' => $isVisible || $field->hasRelatedRecord($adminRecord)],
        ]);
    }

    /**
     * Search the related records that could be added, 25 at a time, in the options shape of relationship fields.
     *
     * A record that belongs to another parent says so in its title, because adding it moves it.
     */
    public function attachable(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): JsonResponse
    {
        $field = $this->authorizedField($adminResource, $adminRecord, $attribute);

        abort_unless($field->isAttachable(), 404);

        $related = $field->relatedResource();

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $field->attachableQuery($adminRecord);

        if (filled($validated['search'] ?? null)) {
            $related->applySearch($query, $validated['search']);
        }

        $records = $related->applySort($query, null, 'desc')->simplePaginate(self::OPTIONS_PER_PAGE);

        return response()->json([
            'data' => array_map(function (Model $record) use ($field, $related): array {
                $title = (string) $related->title($record);
                $currentParent = $field->currentParent($record);

                return [
                    'id' => $record->getKey(),
                    'record_title' => $title,
                    'title' => $currentParent === null
                        ? $title
                        : __('admin::ui.attach_moves_from', ['title' => $title, 'parent' => $field->parentResource()->title($currentParent)]),
                ];
            }, $records->items()),
            'meta' => ['has_more' => $records->hasMorePages()],
        ]);
    }

    /**
     * Add an existing related record to this parent, moving it from any other one.
     */
    public function attach(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute): Response
    {
        $field = $this->authorizedField($adminResource, $adminRecord, $attribute);

        abort_unless($field->isAttachable(), 404);

        $validated = $request->validate(['key' => ['required']]);
        $related = $field->relatedResource();
        $record = $related->query()->whereKey($validated['key'])->first();

        if ($record === null) {
            throw ValidationException::withMessages(['key' => __('validation.exists', ['attribute' => $related->singularLabel()])]);
        }

        $related->authorize(RecordAction::Update, $record);
        $field->assignParent($record, $adminRecord);

        return response()->noContent();
    }

    /**
     * Remove a related record from this parent, leaving it without one.
     */
    public function detach(Resource $adminResource, Model&UrlRoutable $adminRecord, string $attribute, string $key): Response
    {
        $field = $this->authorizedField($adminResource, $adminRecord, $attribute);

        abort_unless($field->isDetachable(), 404);

        $related = $field->relatedResource();
        $record = $field->relatedQuery($adminRecord)->whereKey($key)->firstOrFail();

        $related->authorize(RecordAction::Update, $record);

        if (! $field->foreignKeyIsNullable()) {
            throw ValidationException::withMessages(['key' => __('admin::ui.detach_needs_parent', [
                'name' => mb_strtolower($related->singularLabel()),
                'parent' => mb_strtolower($adminResource->singularLabel()),
            ])]);
        }

        $field->assignParent($record, null);

        return response()->noContent();
    }

    /**
     * Every action needs a HasMany field on the detail page, `view` on the parent and `viewAny` on the related model.
     */
    private function authorizedField(Resource $adminResource, Model $adminRecord, string $attribute): HasMany
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof HasMany && $field->isVisibleOn(FieldContext::Detail), 404);

        $adminResource->authorize(RecordAction::View, $adminRecord);
        $field->relatedResource()->authorizeAbility('viewAny');

        return $field;
    }
}
