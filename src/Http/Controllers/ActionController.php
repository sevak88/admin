<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Http\Controllers\Concerns\ListsRelatedOptions;
use WebtopUs\Admin\Resource;

class ActionController
{
    use ListsRelatedOptions;

    /**
     * Run a record action. Every check that hides its button is made again here.
     *
     * @throws AuthorizationException When the record is not one the action is offered for, or the policy refuses.
     */
    public function record(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $action): Response
    {
        $recordAction = $this->authorizedRecordAction($request, $adminResource, $adminRecord, $action);
        $this->readInput($request, $recordAction, $adminRecord);

        // The action may log in as someone else, as Log in as does, so the entry names who ran it.
        $user = $request->user();
        $before = AuditRecorder::snapshot($adminResource, $adminRecord);
        $result = $recordAction->result($recordAction->run($adminRecord));

        $this->auditAction($adminResource, $adminRecord, $before, $recordAction->key, $recordAction->auditMeta(), $user);

        return $this->respond($result);
    }

    /**
     * Run a standalone action, which needs the viewAny ability like the list it shows on.
     */
    public function standalone(Request $request, Resource $adminResource, string $action): Response
    {
        $standaloneAction = $this->find($adminResource, $request, $action, standalone: true);

        $adminResource->authorizeAbility('viewAny');
        $this->readInput($request, $standaloneAction, null);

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
        [$bulkAction, $records] = $this->authorizedBulkAction($request, $adminResource, $action);

        if ($bulkAction->deletesRecords()) {
            return $this->respond($this->deleteRecords($adminResource, $records));
        }

        $this->readInput($request, $bulkAction, null);

        $before = $records->mapWithKeys(fn (Model $record): array => [$record->getKey() => AuditRecorder::snapshot($adminResource, $record)])->all();
        $result = $bulkAction->result($bulkAction->run($records));

        foreach ($records as $record) {
            $this->auditAction($adminResource, $record, $before[$record->getKey()] ?? null, $bulkAction->key, ['bulk' => true, ...$bulkAction->auditMeta()]);
        }

        return $this->respond($result);
    }

    /**
     * Get the form of a record action, with the values it starts with. Every check of running it is made here too.
     */
    public function recordForm(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $action): JsonResponse
    {
        return $this->respondWithForm($this->authorizedRecordAction($request, $adminResource, $adminRecord, $action), $adminRecord);
    }

    /**
     * Get the form of a standalone action.
     */
    public function standaloneForm(Request $request, Resource $adminResource, string $action): JsonResponse
    {
        $standaloneAction = $this->find($adminResource, $request, $action, standalone: true);

        $adminResource->authorizeAbility('viewAny');

        return $this->respondWithForm($standaloneAction, null);
    }

    /**
     * Get the form of a bulk action for the selected records. The keys are sent in the body, as when running it.
     */
    public function bulkForm(Request $request, Resource $adminResource, string $action): JsonResponse
    {
        [$bulkAction, $records] = $this->authorizedBulkAction($request, $adminResource, $action);

        return $this->respondWithForm($bulkAction, $records);
    }

    /**
     * Search the records a relationship field of a record action's form can choose from.
     *
     * Every check of running the action is made first, then the related resource's viewAny.
     */
    public function recordOptions(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, string $action, string $attribute): JsonResponse
    {
        return $this->respondWithOptions($request, $this->authorizedRecordAction($request, $adminResource, $adminRecord, $action), $attribute);
    }

    /**
     * Search the records a relationship field of a standalone action's form can choose from.
     */
    public function standaloneOptions(Request $request, Resource $adminResource, string $action, string $attribute): JsonResponse
    {
        $standaloneAction = $this->find($adminResource, $request, $action, standalone: true);

        $adminResource->authorizeAbility('viewAny');

        return $this->respondWithOptions($request, $standaloneAction, $attribute);
    }

    /**
     * Search the records a relationship field of a bulk action's form can choose from. The selected keys are sent as `ids`.
     */
    public function bulkOptions(Request $request, Resource $adminResource, string $action, string $attribute): JsonResponse
    {
        [$bulkAction] = $this->authorizedBulkAction($request, $adminResource, $action);

        return $this->respondWithOptions($request, $bulkAction, $attribute);
    }

    /**
     * @throws AuthorizationException When the record is not one the action is offered for, or the policy refuses.
     */
    private function authorizedRecordAction(Request $request, Resource $adminResource, Model $adminRecord, string $action): Action
    {
        $recordAction = $this->find($adminResource, $request, $action, standalone: false);

        if (! $recordAction->isVisibleFor($adminRecord)) {
            throw new AuthorizationException;
        }

        $adminResource->authorize($recordAction->requiredAbility(), $adminRecord);

        return $recordAction;
    }

    /**
     * Find a bulk action and the selected records, every one of which must allow its ability.
     *
     * @return array{0: BulkAction, 1: Collection<int, Model>}
     *
     * @throws AuthorizationException When the list is refused, or any selected record refuses the ability.
     * @throws ValidationException When the keys are invalid, or a selected record is missing or out of scope.
     */
    private function authorizedBulkAction(Request $request, Resource $adminResource, string $action): array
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

        return [$bulkAction, $records];
    }

    /**
     * Check the entered values of an action with fields and hand them to it. Errors are keyed by attribute.
     *
     * @throws ValidationException
     */
    private function readInput(Request $request, Action|BulkAction $action, ?Model $record): void
    {
        $form = $action->form();

        if ($form !== null) {
            $submitted = $request->input('data');
            $action->withInput($form->validate(is_array($submitted) ? $submitted : [], $record));
        }
    }

    /**
     * @param  Model|Collection<int, Model>|null  $subject
     */
    private function respondWithForm(Action|BulkAction $action, Model|Collection|null $subject): JsonResponse
    {
        $definition = $action->formDefinition($subject);

        abort_if($definition === null, 404);

        // Objects, so numeric keys are never read as a list.
        $labels = array_map(fn (string|array $label): string|object => is_array($label) ? (object) $label : $label, $definition['labels']);

        return new JsonResponse(['data' => [...$definition, 'values' => (object) $definition['values'], 'labels' => (object) $labels]]);
    }

    /**
     * List one page of the records a BelongsTo or BelongsToMany field of the action's form offers.
     *
     * @throws AuthorizationException When the related resource's viewAny is refused.
     */
    private function respondWithOptions(Request $request, Action|BulkAction $action, string $attribute): JsonResponse
    {
        $field = $action->form()?->recordChoice($attribute);

        abort_if($field === null, 404);

        /** @var array{search?: string|null} $validated */
        $validated = $request->validate($this->optionPageRules());
        $related = $field->relatedResource();

        $related->authorizeAbility('viewAny');

        return $this->optionPage($related, $field->optionsQuery(), $validated['search'] ?? null);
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

            DB::transaction(function () use ($adminResource, $record): void {
                $adminResource->beforeRecordDeleted($record);
                $record->delete();
            });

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
