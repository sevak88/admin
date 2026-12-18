<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany as HasManyRelation;
use InvalidArgumentException;

/**
 * A list of the related records on the detail page, such as a category's posts.
 *
 * It is never written. The list loads from its own route, one page at a time,
 * so a record with thousands of related records stays fast.
 */
class HasMany extends Field
{
    use ShowsRelatedRecords;

    private int $perPage = 10;

    private bool $isAttachable = false;

    private bool $isDetachable = false;

    public function component(): string
    {
        return 'has-many';
    }

    /**
     * Set how many related records the list shows per page.
     *
     * @throws InvalidArgumentException When the size is outside 1 to 100, the list route's limit.
     */
    public function perPage(int $perPage): static
    {
        if ($perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('A related list shows 1 to 100 records per page.');
        }

        $this->perPage = $perPage;

        return $this;
    }

    public function relatedPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * Let people add an existing related record from a dropdown, which sets its foreign key to this parent.
     *
     * A record that belongs to another parent moves. Each one needs `update` on the related record.
     */
    public function attachable(bool $isAttachable = true): static
    {
        $this->isAttachable = $isAttachable;

        return $this;
    }

    /**
     * Let people remove a related record from this parent, which sets its foreign key to null.
     *
     * The foreign key column must allow null. Each one needs `update` on the related record.
     */
    public function detachable(bool $isDetachable = true): static
    {
        $this->isDetachable = $isDetachable;

        return $this;
    }

    public function isAttachable(): bool
    {
        return $this->isAttachable;
    }

    public function isDetachable(): bool
    {
        return $this->isDetachable;
    }

    /**
     * Point a related record at a parent, or at no parent with null, and save it.
     */
    public function assignParent(Model $related, ?Model $parent): void
    {
        $relation = $this->relation($parent ?? $this->parentResource()::newModel());

        $related->setAttribute($relation->getForeignKeyName(), $parent === null ? null : $relation->getParentKey());
        $related->save();
    }

    /**
     * Get the related records that could be added to a parent: in the related resource's scope and not already its own.
     *
     * @return Builder<Model>
     */
    public function attachableQuery(Model $parent): Builder
    {
        $relation = $this->relation($parent);

        return $this->relatedResource()->query()->where(function (Builder $query) use ($relation): void {
            $query->whereNull($relation->getQualifiedForeignKeyName())
                ->orWhere($relation->getQualifiedForeignKeyName(), '!=', $relation->getParentKey());
        });
    }

    /**
     * Get the parent a related record belongs to now, through this relationship's foreign key.
     */
    public function currentParent(Model $related): ?Model
    {
        $foreignKey = $this->relation($this->parentResource()::newModel())->getForeignKeyName();
        $parentKey = $related->getAttribute($foreignKey);

        return $parentKey === null ? null : $this->parentResource()::newModel()->newQuery()->whereKey($parentKey)->first();
    }

    /**
     * Determine whether the foreign key column allows null, so a related record can be removed from its parent.
     */
    public function foreignKeyIsNullable(): bool
    {
        $relatedModel = $this->relatedResource()::newModel();
        $foreignKey = $this->relation($this->parentResource()::newModel())->getForeignKeyName();

        foreach ($relatedModel->getConnection()->getSchemaBuilder()->getColumns($relatedModel->getTable()) as $column) {
            if ($column['name'] === $foreignKey) {
                return (bool) $column['nullable'];
            }
        }

        return false;
    }

    /**
     * Get the related records of one parent, through the related resource's query, so its scoping applies.
     *
     * @return Builder<Model>
     */
    public function relatedQuery(Model $record): Builder
    {
        $relation = $this->relation($record);

        return $this->relatedResource()->query()
            ->where($relation->getQualifiedForeignKeyName(), $relation->getParentKey());
    }

    /**
     * `panel` puts the list in its own section on the detail page. `inverse` names the related
     * resource's BelongsTo field for this relationship, so its create form can start with the parent chosen.
     */
    public function meta(): array
    {
        return [
            'panel' => true,
            'resource' => $this->relatedResource()::uriKey(),
            'inverse' => $this->inverseAttribute(),
            'attachable' => $this->isAttachable,
            'detachable' => $this->isDetachable,
        ];
    }

    protected function relationClass(): string
    {
        return HasManyRelation::class;
    }
}
