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
use WebtopUs\Admin\Ordering\Tree;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class MoveController
{
    /**
     * Move one record of a nested resource under a parent, or to the top level, after or before one of its new siblings.
     *
     * Without a sibling it goes last under the parent. It takes a free position between
     * its neighbours, or the fewest siblings next to it move by one to make room, so
     * records on other pages keep their places. The record and every sibling that moves
     * need the update ability, or nothing is written.
     *
     * @throws AuthorizationException When the list is refused, or a moved record refuses the update ability.
     * @throws ValidationException When a key is invalid, a record is missing or out of scope, or the move would make a loop or nest too deep.
     */
    public function __invoke(Request $request, Resource $adminResource): Response
    {
        $tree = $adminResource->tree();

        abort_if($tree === null || ! $tree->reorder()->isAvailableTo($request->user()), 404);

        $adminResource->authorizeAbility('viewAny');

        $key = ['nullable', Rule::anyOf([['integer'], ['string', 'max:255']])];

        /** @var array{id: int|string, parent?: int|string|null, after?: int|string|null, before?: int|string|null} $validated */
        $validated = $request->validate([
            'id' => ['required', Rule::anyOf([['integer'], ['string', 'max:255']])],
            'parent' => ['present', ...$key],
            'after' => [...$key, 'prohibits:before'],
            'before' => $key,
        ]);

        DB::transaction(function () use ($adminResource, $tree, $validated): void {
            $this->move($adminResource, $tree, $validated);
        });

        return response()->noContent();
    }

    /**
     * @param  array{id: int|string, parent?: int|string|null, after?: int|string|null, before?: int|string|null}  $validated
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function move(Resource $adminResource, Tree $tree, array $validated): void
    {
        $reorder = $tree->reorder();
        $column = $reorder->column;
        $record = $this->find($adminResource, $validated['id'], 'id');
        $parent = isset($validated['parent']) ? $this->find($adminResource, $validated['parent'], 'parent') : null;
        $parentKey = $parent?->getKey();
        $problem = $tree->problemWithParent($record, $parentKey);

        if ($problem !== null) {
            throw ValidationException::withMessages(['parent' => $problem]);
        }

        [$anchorField, $anchorKey] = match (true) {
            isset($validated['after']) => ['after', $validated['after']],
            isset($validated['before']) => ['before', $validated['before']],
            default => [null, null],
        };
        $anchor = $anchorField === null ? null : $this->find($adminResource, $anchorKey, $anchorField);

        if ($anchor !== null && ($anchor->is($record) || ! $this->sameKey($reorder->parentKeyOf($anchor), $parentKey))) {
            throw ValidationException::withMessages([(string) $anchorField => __('admin::ui.reorder_records_missing')]);
        }

        $isSameParent = $this->sameKey($reorder->parentKeyOf($record), $parentKey);
        $siblings = $this->siblings($tree, $parentKey, $record);

        if (! $this->hasOwnPositions($siblings, $column) || ($isSameParent && ! is_numeric($record->getAttribute($column)))) {
            $reorder->renumber($tree->siblings($parentKey));
            $record->refresh();
            $siblings = $this->siblings($tree, $parentKey, $record);
        }

        $keys = $siblings->map(fn (Model $sibling): string => (string) $sibling->getKey())->all();
        $anchorIndex = $anchor === null ? false : array_search((string) $anchor->getKey(), $keys, true);
        $index = match (true) {
            $anchorIndex === false => count($keys),
            $anchorField === 'after' => $anchorIndex + 1,
            default => $anchorIndex,
        };
        $positions = array_values($siblings->map(fn (Model $sibling): int => (int) $sibling->getAttribute($column))->all());
        $current = $record->getAttribute($column);

        // Already between those neighbours: nothing changes.
        if ($isSameParent && is_numeric($current) && ($positions[$index - 1] ?? PHP_INT_MIN) < (int) $current && (int) $current < ($positions[$index] ?? PHP_INT_MAX)) {
            return;
        }

        $placement = Tree::placement($positions, $index);
        $shifted = [];

        foreach ($placement['shifts'] as $siblingIndex => $position) {
            $shifted[] = [$siblings[$siblingIndex], $position];
        }

        $adminResource->authorize(RecordAction::Update, $record);

        foreach ($shifted as [$sibling]) {
            $adminResource->authorize(RecordAction::Update, $sibling);
        }

        foreach ($shifted as [$sibling, $position]) {
            $this->save($adminResource, $sibling, [$column => $position], $column);
        }

        $this->save(
            $adminResource,
            $record,
            [$tree->parentColumn() => $parentKey, $column => $placement['position']],
            $column,
            $isSameParent ? null : ['from' => $reorder->parentKeyOf($record), 'to' => $parentKey],
        );
    }

    /**
     * Save new values on a record, with a `reordered` entry naming its old and new position, and its parent when that changed.
     *
     * @param  array<string, mixed>  $values
     * @param  array{from: mixed, to: mixed}|null  $parentChange
     */
    private function save(Resource $adminResource, Model $record, array $values, string $column, ?array $parentChange = null): void
    {
        $before = AuditRecorder::snapshot($adminResource, $record);
        $from = $record->getAttribute($column);

        $record->forceFill($values)->save();

        $meta = ['position' => ['from' => is_numeric($from) ? (int) $from : null, 'to' => (int) $record->getAttribute($column)]];

        if ($parentChange !== null) {
            $meta['parent'] = $parentChange;
        }

        AuditRecorder::record($adminResource, $record, AuditEvent::Reordered, $before, AuditRecorder::snapshot($adminResource, $record), meta: $meta);
    }

    /**
     * Load a record through the resource's query, locked until the move is saved.
     *
     * @throws ValidationException When the key is not a record of the query.
     */
    private function find(Resource $adminResource, int|string $key, string $field): Model
    {
        $record = $adminResource->query()->whereKey($key)->lockForUpdate()->first();

        if (! $record instanceof Model) {
            throw ValidationException::withMessages([$field => __('admin::ui.reorder_records_missing')]);
        }

        return $record;
    }

    /**
     * The record's new siblings in their order, without the record, locked until the move is saved.
     *
     * @return Collection<int, Model>
     */
    private function siblings(Tree $tree, mixed $parentKey, Model $record): Collection
    {
        return $tree->reorder()->apply($tree->siblings($parentKey)->whereKeyNot($record->getKey()))->lockForUpdate()->get()->values();
    }

    /**
     * Whether every sibling has a position, and none shares one.
     *
     * @param  Collection<int, Model>  $siblings
     */
    private function hasOwnPositions(Collection $siblings, string $column): bool
    {
        $positions = $siblings->map(fn (Model $sibling): mixed => $sibling->getAttribute($column));

        return $positions->every(fn (mixed $position): bool => is_numeric($position)) && $positions->map(fn (mixed $position): int => (int) $position)->unique()->count() === $positions->count();
    }

    private function sameKey(mixed $first, mixed $second): bool
    {
        return $first === null ? $second === null : $second !== null && (string) $first === (string) $second;
    }
}
