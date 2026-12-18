<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Http\Requests\IndexRecordsRequest;
use WebtopUs\Admin\Http\Requests\StoreRecordRequest;
use WebtopUs\Admin\Http\Requests\UpdateRecordRequest;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\Http\Resources\TreeRecordCollection;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class RecordController
{
    /**
     * List records with search, sorting, and pagination.
     *
     * A nested resource asked for its tree pages through its top level records, and
     * sends everything under each of them after it, with its place in the tree.
     */
    public function index(IndexRecordsRequest $request, Resource $adminResource): AnonymousResourceCollection
    {
        $with = $adminResource->relationshipsFor(FieldContext::Index);
        $query = $adminResource->query()->with($with);
        $activeFilters = $request->applyListing($query);
        $tree = $request->listsTree($activeFilters) ? $adminResource->tree() : null;

        $tree?->limitToTopLevel($query);

        $records = $query
            ->paginate($request->integer('per_page', $adminResource->perPage()))
            ->withQueryString();

        $additional = ['filters' => (object) $activeFilters, 'tree' => $tree !== null];

        if ($tree !== null) {
            $from = $records->firstItem();
            $to = $records->lastItem();

            $records->setCollection(collect($tree->listing($records->getCollection(), $with))->map(
                fn (array $row): RecordResource => new RecordResource($row[0], $adminResource, FieldContext::Index, $row[1]),
            ));

            return (new TreeRecordCollection($records, $from, $to))->additional($additional);
        }

        $records->through(fn (Model $record): RecordResource => new RecordResource($record, $adminResource, FieldContext::Index));

        return RecordResource::collection($records)->additional($additional);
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

        DB::transaction(function () use ($adminResource, $adminRecord): void {
            $adminResource->beforeRecordDeleted($adminRecord);
            $adminRecord->delete();
        });

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::Deleted, $before, null);

        $adminResource->afterRecordDeleted($adminRecord);

        return response()->noContent();
    }
}
