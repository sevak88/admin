<?php

namespace Sevak88\Admin\Http\Controllers;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Sevak88\Admin\Audit\AuditEvent;
use Sevak88\Admin\Audit\AuditRecorder;
use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\Http\Requests\IndexRecordsRequest;
use Sevak88\Admin\Http\Requests\StoreRecordRequest;
use Sevak88\Admin\Http\Requests\UpdateRecordRequest;
use Sevak88\Admin\Http\Resources\RecordResource;
use Sevak88\Admin\RecordAction;
use Sevak88\Admin\Resource;

class RecordController
{
    /**
     * List records with search, sorting, and pagination.
     */
    public function index(IndexRecordsRequest $request, Resource $adminResource): AnonymousResourceCollection
    {
        $query = $adminResource->query()->with($adminResource->relationshipsFor(FieldContext::Index));
        $activeFilters = $request->applyListing($query);

        $records = $query
            ->paginate($request->integer('per_page', $adminResource->perPage()))
            ->withQueryString()
            ->through(fn (Model $record): RecordResource => new RecordResource($record, $adminResource, FieldContext::Index));

        return RecordResource::collection($records)->additional(['filters' => (object) $activeFilters]);
    }

    public function store(StoreRecordRequest $request, Resource $adminResource): JsonResponse
    {
        $record = $adminResource::newModel();

        $request->saveRecord($record);
        $record->refresh();

        AuditRecorder::record($adminResource, $record, AuditEvent::Created, null, AuditRecorder::snapshot($adminResource, $record));

        return (new RecordResource($record, $adminResource, FieldContext::Detail))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Resource $adminResource, Model&UrlRoutable $adminRecord): RecordResource
    {
        $adminResource->authorize(RecordAction::View, $adminRecord);

        return new RecordResource($adminRecord, $adminResource, FieldContext::Detail);
    }

    /**
     * Get the current values for the edit form.
     */
    public function edit(Resource $adminResource, Model&UrlRoutable $adminRecord): RecordResource
    {
        $adminResource->authorize(RecordAction::Update, $adminRecord);

        return new RecordResource($adminRecord, $adminResource, FieldContext::Update);
    }

    public function update(UpdateRecordRequest $request, Resource $adminResource, Model&UrlRoutable $adminRecord): RecordResource
    {
        $before = AuditRecorder::snapshot($adminResource, $adminRecord);

        $request->saveRecord($adminRecord);
        $adminRecord->refresh();

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::Updated, $before, AuditRecorder::snapshot($adminResource, $adminRecord));

        return new RecordResource($adminRecord, $adminResource, FieldContext::Detail);
    }

    public function destroy(Resource $adminResource, Model&UrlRoutable $adminRecord): Response
    {
        $adminResource->authorize(RecordAction::Delete, $adminRecord);

        $before = AuditRecorder::snapshot($adminResource, $adminRecord);

        $adminRecord->delete();

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::Deleted, $before, null);

        $adminResource->afterRecordDeleted($adminRecord);

        return response()->noContent();
    }
}
