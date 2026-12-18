<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class ReorderController
{
    /**
     * Put the sent records in the order they are listed in, as the admin dragged them on a list page.
     *
     * The records swap their own positions among themselves, so records on other
     * pages keep theirs. Moving a record to the next or previous page sends the
     * page plus the neighbouring page's nearest record, so one more key than the
     * largest page size is allowed. Every record whose position changes needs the update
     * ability, or nothing is written.
     *
     * @throws AuthorizationException When the list is refused, or a moved record refuses the update ability.
     * @throws ValidationException When the keys are invalid, or a record is missing or out of scope.
     */
    public function __invoke(Request $request, Resource $adminResource): Response
    {
        $reorder = $adminResource->reorder();

        // Nested records keep an order per parent, so they move one at a time through MoveController.
        abort_if($reorder === null || $reorder->isNested() || ! $reorder->isAvailableTo($request->user()), 404);

        $adminResource->authorizeAbility('viewAny');

        /** @var array{ids: list<int|string>} $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:2', 'max:'.(max($adminResource->pageSizes()) + 1)],
            'ids.*' => ['required', 'distinct', Rule::anyOf([['integer'], ['string', 'max:255']])],
        ]);

        DB::transaction(function () use ($adminResource, $reorder, $validated): void {
            $records = $this->load($adminResource, $reorder, $validated['ids']);

            if (! $this->hasOwnPositions($records, $reorder)) {
                $reorder->renumber($adminResource->query());
                $records = $this->load($adminResource, $reorder, $validated['ids']);
            }

            $positions = $records->map(fn (Model $record): int => (int) $record->getAttribute($reorder->column))->sort()->values()->all();
            $moves = [];

            foreach ($validated['ids'] as $index => $key) {
                $record = $records->get((string) $key);

                if ($record instanceof Model && (int) $record->getAttribute($reorder->column) !== $positions[$index]) {
                    $moves[] = [$record, $positions[$index]];
                }
            }

            foreach ($moves as [$record]) {
                $adminResource->authorize(RecordAction::Update, $record);
            }

            foreach ($moves as [$record, $position]) {
                $before = AuditRecorder::snapshot($adminResource, $record);
                $from = (int) $record->getAttribute($reorder->column);

                $record->setAttribute($reorder->column, $position);
                $record->save();

                AuditRecorder::record($adminResource, $record, AuditEvent::Reordered, $before, AuditRecorder::snapshot($adminResource, $record), meta: ['position' => ['from' => $from, 'to' => $position]]);
            }
        });

        return response()->noContent();
    }

    /**
     * Load the records through the resource's query, keyed by key as text.
     *
     * @param  list<int|string>  $keys
     * @return Collection<string, Model>
     *
     * @throws ValidationException When a key is not a record of the query.
     */
    private function load(Resource $adminResource, Reorder $reorder, array $keys): Collection
    {
        $records = $adminResource->query()->whereKey($keys)->lockForUpdate()->get()->keyBy(fn (Model $record): string => (string) $record->getKey());

        if ($records->count() !== count($keys)) {
            throw ValidationException::withMessages(['ids' => __('admin::ui.reorder_records_missing')]);
        }

        return $records;
    }

    /**
     * Whether every record has a position, and none shares one, so they can swap them.
     *
     * @param  Collection<string, Model>  $records
     */
    private function hasOwnPositions(Collection $records, Reorder $reorder): bool
    {
        $positions = $records->map(fn (Model $record): mixed => $record->getAttribute($reorder->column));

        return $positions->every(fn (mixed $position): bool => is_numeric($position)) && $positions->map(fn (mixed $position): int => (int) $position)->unique()->count() === $positions->count();
    }
}
