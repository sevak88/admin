<?php

namespace Sevak88\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Sevak88\Admin\Actions\Action;
use Sevak88\Admin\Actions\ActionResult;
use Sevak88\Admin\Actions\BulkAction;
use Sevak88\Admin\Audit\AuditEvent;
use Sevak88\Admin\Audit\AuditRecorder;
use Sevak88\Admin\Resource;
use Symfony\Component\HttpFoundation\Response;

class ActionController
{
    /**
     * Run a record action. Every check that hides its button is made again here.
     *
     * @throws AuthorizationException When the record is not one the action is offered for, or the policy refuses.
     */
    public function record(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $action): Response
    {
        $recordAction = $this->find($adminResource, $request, $action, standalone: false);

        if (! $recordAction->isVisibleFor($adminRecord)) {
            throw new AuthorizationException;
        }

        $adminResource->authorize($recordAction->requiredAbility(), $adminRecord);

        // The action may log in as someone else, as Log in as does, so the entry names who ran it.
        $user = $request->user();
        $before = AuditRecorder::snapshot($adminResource, $adminRecord);
        $result = $recordAction->result($recordAction->run($adminRecord));

        $this->auditAction($adminResource, $adminRecord, $before, $recordAction->key, user: $user);

        return $this->respond($result);
    }

    /**
     * Run a standalone action, which needs the viewAny ability like the list it shows on.
     */
    public function standalone(Request $request, Resource $adminResource, string $action): Response
    {
        $standaloneAction = $this->find($adminResource, $request, $action, standalone: true);

        $adminResource->authorizeAbility('viewAny');

        return $this->respond($standaloneAction->result($standaloneAction->run(null)));
    }

    /**
     * Run a bulk action on the records selected on a list page.
     *
     * Every selected key must be a record of the resource's query, and every record
     * must allow the action's ability, or nothing runs.
     *
     * @throws AuthorizationException When the list is refused, or any selected record refuses the ability.
     * @throws ValidationException When the keys are invalid, or a selected record is missing or out of scope.
     */
    public function bulk(Request $request, Resource $adminResource, string $action): Response
    {
        $adminResource->authorizeAbility('viewAny');

        $bulkAction = $this->findBulk($adminResource, $request, $action);

        /** @var array{ids: array<int, int|string>} $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.max($adminResource->pageSizes())],
            'ids.*' => ['required', 'distinct', Rule::anyOf([['integer'], ['string', 'max:255']])],
        ]);

        $records = $adminResource->query()->whereKey($validated['ids'])->get();

        if ($records->count() !== count($validated['ids'])) {
            throw ValidationException::withMessages(['ids' => __('admin::ui.bulk_records_missing')]);
        }

        foreach ($records as $record) {
            $adminResource->authorize($bulkAction->requiredAbility(), $record);
        }

        if ($bulkAction->deletesRecords()) {
            return $this->respond($this->deleteRecords($adminResource, $records));
        }

        $before = $records->mapWithKeys(fn (Model $record): array => [$record->getKey() => AuditRecorder::snapshot($adminResource, $record)])->all();
        $result = $bulkAction->result($bulkAction->run($records));

        foreach ($records as $record) {
            $this->auditAction($adminResource, $record, $before[$record->getKey()] ?? null, $bulkAction->key, ['bulk' => true]);
        }

        return $this->respond($result);
    }

    /**
     * Delete the records as the delete button does, so fields remove their files too.
     *
     * @param  Collection<int, Model>  $records
     */
    private function deleteRecords(Resource $adminResource, Collection $records): ActionResult
    {
        foreach ($records as $record) {
            $before = AuditRecorder::snapshot($adminResource, $record);

            $record->delete();

            AuditRecorder::record($adminResource, $record, AuditEvent::Deleted, $before, null, meta: ['bulk' => true]);

            $adminResource->afterRecordDeleted($record);
        }

        $name = $records->count() === 1 ? $adminResource->singularLabel() : $adminResource->label();

        return ActionResult::message(__('admin::ui.bulk_deleted', ['count' => $records->count(), 'name' => Str::lower($name)]));
    }

    /**
     * Record that an action ran, with what it changed. A record the action deleted is compared with nothing.
     *
     * @param  array<string, array{label: string, value: mixed, display: mixed, masked: bool}>|null  $before
     * @param  array<string, mixed>  $meta
     */
    private function auditAction(Resource $adminResource, Model $record, ?array $before, string $action, array $meta = [], ?Authenticatable $user = null): void
    {
        if ($before === null) {
            return;
        }

        $fresh = $record->fresh();

        AuditRecorder::record($adminResource, $record, AuditEvent::Action, $before, $fresh === null ? $before : AuditRecorder::snapshot($adminResource, $fresh), $action, $fresh === null ? [...$meta, 'deleted' => true] : $meta, $user);
    }

    /**
     * Find a declared action of the right kind that the admin may see. Link actions never run on the server.
     */
    private function find(Resource $adminResource, Request $request, string $key, bool $standalone): Action
    {
        foreach ($adminResource->actionsFor($request->user()) as $action) {
            if ($action->key === $key && $action->isStandalone() === $standalone && ! $action->isLink()) {
                return $action;
            }
        }

        abort(404);
    }

    /**
     * Find a declared bulk action that the admin may see.
     */
    private function findBulk(Resource $adminResource, Request $request, string $key): BulkAction
    {
        foreach ($adminResource->bulkActionsFor($request->user()) as $action) {
            if ($action->key === $key) {
                return $action;
            }
        }

        abort(404);
    }

    private function respond(ActionResult $result): Response
    {
        if ($result->response !== null) {
            return $result->response;
        }

        return new JsonResponse(['data' => $result->toArray()]);
    }
}
