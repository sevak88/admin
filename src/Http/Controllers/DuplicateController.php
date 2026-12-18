<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use WebtopUs\Admin\Actions\Duplicate;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class DuplicateController
{
    /**
     * Get the create form's starting values for a copy of the record.
     *
     * Only for duplication through the form. With a handler, the copy is made by store().
     */
    public function show(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord): JsonResponse
    {
        $duplicate = $this->duplicateFor($request, $adminResource, $adminRecord);

        abort_if($duplicate->usesHandler(), 404);

        return new JsonResponse(['data' => [
            'id' => $adminRecord->getRouteKey(),
            'title' => $adminResource->title($adminRecord),
            ...$duplicate->values($adminResource, $adminRecord),
        ]]);
    }

    /**
     * Make the copy with the resource's own handler, and return it in the detail shape.
     *
     * @throws LogicException When the handler returns anything but a saved record of the resource's model.
     */
    public function store(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord): JsonResponse
    {
        $duplicate = $this->duplicateFor($request, $adminResource, $adminRecord);

        abort_unless($duplicate->usesHandler(), 404);

        $copy = $duplicate->run($adminRecord);
        $model = $adminResource::model();

        if (! $copy instanceof $model || ! $copy->exists || $copy->is($adminRecord)) {
            throw new LogicException($adminResource::class.' duplicates with a handler that must return a new, saved '.$model.'.');
        }

        $copy->refresh();

        AuditRecorder::record($adminResource, $copy, AuditEvent::Created, null, AuditRecorder::snapshot($adminResource, $copy), meta: ['duplicate_of' => (string) $adminRecord->getKey()]);

        return (new RecordResource($copy, $adminResource, FieldContext::Detail))
            ->additional(['message' => __('admin::ui.duplicated', ['title' => $adminResource->title($adminRecord)])])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * A resource without duplication, or an admin canRun() refuses, gets 404. A refused ability is 403.
     */
    private function duplicateFor(Request $request, Resource $adminResource, Model $adminRecord): Duplicate
    {
        $duplicate = $adminResource->duplicate();

        abort_if($duplicate === null || ! $duplicate->isAvailableTo($request->user()), 404);

        $adminResource->authorize(RecordAction::Create);
        $adminResource->authorize(RecordAction::View, $adminRecord);

        return $duplicate;
    }
}
