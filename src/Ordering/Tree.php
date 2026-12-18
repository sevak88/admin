<?php

namespace WebtopUs\Admin\Ordering;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;
use LogicException;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Resource;

/**
 * The records of a resource whose Reorder is nested(), read and changed as a tree.
 *
 * Each record holds its parent's key, and its position counts among its siblings.
 * Walks up and down the tree read the table without scopes, so hidden or deleted
 * records still count, and they stop after Reorder::DEPTH_LIMIT levels, so a
 * broken tree with a loop in it never hangs a request.
 */
final class Tree
{
    private readonly string $parentColumn;

    /**
     * @throws LogicException When the ordering is not nested.
     */
    public function __construct(private readonly Resource $resource, private readonly Reorder $reorder)
    {
        $this->parentColumn = $reorder->parentColumn() ?? throw new LogicException('The ordering is not nested.');
    }

    public function reorder(): Reorder
    {
        return $this->reorder;
    }

    public function parentColumn(): string
    {
        return $this->parentColumn;
    }

    /**
     * What the list needs to draw the tree: the levels set with maxDepth(), or null.
     *
     * @return array{max_depth: int|null}
     */
    public function toDefinition(): array
    {
        return ['max_depth' => $this->reorder->depthLimit()];
    }

    /**
     * Limit a list to the top level: records without a parent, and records whose parent is not in the resource's query,
     * so a record under a hidden or missing parent is still listed.
     *
     * @param  Builder<Model>  $query
     */
    public function limitToTopLevel(Builder $query): void
    {
        $column = $query->qualifyColumn($this->parentColumn);
        $listed = $this->resource->query();
        $listed->select($listed->qualifyColumn($listed->getModel()->getKeyName()));

        $query->where(fn (Builder $topLevel): Builder => $topLevel->whereNull($column)->orWhereNotIn($column, $listed));
    }

    /**
     * The listed top level records with everything under them, in the order the tree shows them.
     *
     * Each record comes with its parent's key (null at the top), its depth (0 at the top) and its number of children.
     *
     * @param  iterable<Model>  $topLevel
     * @param  array<int|string, mixed>  $with  Relationships to load on the records under them, as on the list.
     * @return list<array{0: Model, 1: array{parent: mixed, depth: int, children: int}}>
     */
    public function listing(iterable $topLevel, array $with = []): array
    {
        /** @var array<string, list<Model>> $childrenOf */
        $childrenOf = [];
        $level = collect($topLevel)->values();

        for ($depth = 1; $level->isNotEmpty() && $depth < Reorder::DEPTH_LIMIT; $depth++) {
            $query = $this->resource->query()->with($with);
            $query->whereIn($query->qualifyColumn($this->parentColumn), $level->map(fn (Model $record): mixed => $record->getKey())->all());
            $level = $this->reorder->apply($query)->get();

            foreach ($level as $child) {
                $childrenOf[(string) $child->getAttribute($this->parentColumn)][] = $child;
            }
        }

        $rows = [];

        $visit = function (Model $record, mixed $parentKey, int $depth) use (&$visit, &$rows, $childrenOf): void {
            $children = $childrenOf[(string) $record->getKey()] ?? [];
            $rows[] = [$record, ['parent' => $parentKey, 'depth' => $depth, 'children' => count($children)]];

            foreach ($children as $child) {
                $visit($child, $record->getRouteKey(), $depth + 1);
            }
        };

        foreach ($topLevel as $record) {
            $visit($record, null, 0);
        }

        return $rows;
    }

    /**
     * The keys above a record, from its parent up to the top, as text.
     *
     * @return list<string>
     */
    public function ancestorKeys(mixed $key): array
    {
        $keys = [];
        $current = $key;

        while ($current !== null && count($keys) < Reorder::DEPTH_LIMIT) {
            $parent = $this->table()->where($this->keyName(), $current)->value($this->parentColumn);

            if ($parent === null || (string) $parent === (string) $key || in_array((string) $parent, $keys, true)) {
                break;
            }

            $keys[] = (string) $parent;
            $current = $parent;
        }

        return $keys;
    }

    /**
     * How many levels a record and everything under it span, 1 for a record without children.
     */
    public function height(Model $record): int
    {
        $levels = 1;
        $seen = [(string) $record->getKey()];
        $keys = [$record->getKey()];

        while ($levels < Reorder::DEPTH_LIMIT) {
            $keys = array_values(array_filter(
                $this->table()->whereIn($this->parentColumn, $keys)->pluck($this->keyName())->all(),
                fn (mixed $key): bool => ! in_array((string) $key, $seen, true),
            ));

            if ($keys === []) {
                break;
            }

            $seen = [...$seen, ...array_map(fn (mixed $key): string => (string) $key, $keys)];
            $levels++;
        }

        return $levels;
    }

    /**
     * Why the record cannot go under the given parent, or null when it can.
     *
     * A record cannot go under itself or anything under it, and the deepest record
     * it carries along must stay within the tree's levels.
     */
    public function problemWithParent(Model $record, mixed $parentKey): ?string
    {
        if ($parentKey !== null && $record->exists) {
            $key = (string) $record->getKey();

            if ((string) $parentKey === $key || in_array($key, $this->ancestorKeys($parentKey), true)) {
                return __('admin::ui.reorder_parent_cycle');
            }
        }

        $depth = $parentKey === null ? 0 : count($this->ancestorKeys($parentKey)) + 1;
        $height = $record->exists ? $this->height($record) : 1;

        if ($depth + $height > $this->reorder->levels()) {
            return __('admin::ui.reorder_too_deep', ['levels' => $this->reorder->levels()]);
        }

        return null;
    }

    /**
     * Check and place a record a form is saving: a new record goes last under its parent, and so does one whose parent changed.
     *
     * @throws ValidationException When the parent would make a loop or nest too deep.
     */
    public function place(Model $record): void
    {
        $parentKey = $record->getAttribute($this->parentColumn);
        $isMoved = $record->exists && $record->isDirty($this->parentColumn);

        if (! $record->exists || $isMoved) {
            $problem = $this->problemWithParent($record, $parentKey);

            if ($problem !== null) {
                throw ValidationException::withMessages([$this->parentAttribute($record) => $problem]);
            }
        }

        if (! $record->exists) {
            $this->reorder->placeNewRecord($this->resource->query(), $record);
        } elseif ($isMoved && ! $record->isDirty($this->reorder->column)) {
            $record->setAttribute($this->reorder->column, $this->reorder->nextPosition($this->siblings($parentKey)->whereKeyNot($record->getKey())));
        }
    }

    /**
     * Move a record's children up to its own parent, in its place, before it is deleted, so they are kept.
     *
     * Every record holding its key moves, including hidden and soft deleted ones, so a
     * foreign key that cascades deletes none of them. The siblings after it make room with
     * plain updates, as renumbering does, and each moved child gets a `reordered` entry.
     */
    public function releaseChildren(Model $record): void
    {
        $model = $record->newInstance();
        $key = $record->getKey();
        $parentKey = $record->getAttribute($this->parentColumn);
        $children = $this->reorder->apply($model->newQueryWithoutScopes()->where($this->parentColumn, $key))->get();

        if ($children->isEmpty()) {
            return;
        }

        $position = $record->getAttribute($this->reorder->column);
        $siblings = fn (): Builder => $this->reorder->siblings($model->newQueryWithoutScopes(), $parentKey)->whereKeyNot($key);

        if (is_numeric($position)) {
            $start = (int) $position;

            if ($children->count() > 1) {
                $siblings()->where($this->reorder->column, '>', $start)->toBase()->increment($this->reorder->column, $children->count() - 1);
            }
        } else {
            $start = $this->reorder->nextPosition($siblings());
        }

        foreach ($children->values() as $index => $child) {
            $before = AuditRecorder::snapshot($this->resource, $child);
            $from = $child->getAttribute($this->reorder->column);

            $child->setAttribute($this->parentColumn, $parentKey);
            $child->setAttribute($this->reorder->column, $start + $index);
            $child->save();

            AuditRecorder::record($this->resource, $child, AuditEvent::Reordered, $before, AuditRecorder::snapshot($this->resource, $child), meta: [
                'position' => ['from' => is_numeric($from) ? (int) $from : null, 'to' => $start + $index],
                'parent' => ['from' => $key, 'to' => $parentKey],
                'parent_deleted' => true,
            ]);
        }
    }

    /**
     * Put a restored record last under its parent, or last at the top level when its parent is gone or still deleted.
     *
     * Its children moved up when it was deleted, so it comes back alone.
     */
    public function placeRestored(Model $record): void
    {
        $parentKey = $record->getAttribute($this->parentColumn);

        if ($parentKey !== null && ! $this->resource->query()->whereKey($parentKey)->exists()) {
            $parentKey = null;
            $record->setAttribute($this->parentColumn, null);
        }

        $record->setAttribute($this->reorder->column, $this->reorder->nextPosition($this->siblings($parentKey)->whereKeyNot($record->getKey())));

        if ($record->isDirty()) {
            $record->save();
        }
    }

    /**
     * The resource's records under a parent, or at the top level for null.
     *
     * @return Builder<Model>
     */
    public function siblings(mixed $parentKey): Builder
    {
        return $this->reorder->siblings($this->resource->query(), $parentKey);
    }

    /**
     * Where a record goes among siblings with the given positions, in their order, and which siblings make room.
     *
     * It takes a free number between its neighbours when there is one. Otherwise the
     * shorter run of consecutive siblings on either side moves by one, up to the
     * first gap, so as few records change as possible and none share a number.
     *
     * @param  list<int>  $positions  The siblings' positions, ascending, without the record.
     * @param  int  $index  How many of those siblings come before the record.
     * @return array{position: int, shifts: array<int, int>} The record's position, and new positions by sibling index.
     */
    public static function placement(array $positions, int $index): array
    {
        $previous = $positions[$index - 1] ?? null;
        $next = $positions[$index] ?? null;

        if ($next === null) {
            return ['position' => ($previous ?? 0) + 1, 'shifts' => []];
        }

        if ($previous === null ? $next > 1 : $next - $previous > 1) {
            return ['position' => $previous === null ? $next - 1 : $previous + 1, 'shifts' => []];
        }

        $last = $index;

        while (isset($positions[$last + 1]) && $positions[$last + 1] === $positions[$last] + 1) {
            $last++;
        }

        $forward = [];

        for ($sibling = $index; $sibling <= $last; $sibling++) {
            $forward[$sibling] = $positions[$sibling] + 1;
        }

        if ($previous !== null) {
            $first = $index - 1;

            while (isset($positions[$first - 1]) && $positions[$first - 1] === $positions[$first] - 1) {
                $first--;
            }

            if ($positions[$first] > 1 && $index - $first < count($forward)) {
                $backward = [];

                for ($sibling = $first; $sibling < $index; $sibling++) {
                    $backward[$sibling] = $positions[$sibling] - 1;
                }

                return ['position' => $previous, 'shifts' => $backward];
            }
        }

        return ['position' => $next, 'shifts' => $forward];
    }

    /**
     * The form field that writes the parent, for validation messages: the BelongsTo on the parent column, or the column.
     */
    private function parentAttribute(Model $record): string
    {
        foreach ($this->resource->flatFields() as $field) {
            if ($field instanceof BelongsTo && method_exists($record, $field->relationship())) {
                $relation = $record->{$field->relationship()}();

                if ($relation instanceof BelongsToRelation && $relation->getForeignKeyName() === $this->parentColumn) {
                    return $field->attribute;
                }
            }
        }

        return $this->parentColumn;
    }

    private function table(): QueryBuilder
    {
        return $this->resource::newModel()->newQueryWithoutScopes()->toBase();
    }

    private function keyName(): string
    {
        return $this->resource::newModel()->getKeyName();
    }
}
