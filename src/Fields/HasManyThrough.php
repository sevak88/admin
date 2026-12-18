<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough as HasManyThroughRelation;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\ReadsThroughRecords;

/**
 * A list of the records related through another model, such as a country's posts through its users.
 *
 * It searches and pages like HasMany, and is read only: records are added and
 * removed on the model in between.
 */
class HasManyThrough extends HasMany
{
    use ReadsThroughRecords;

    public function component(): string
    {
        return 'has-many-through';
    }

    /**
     * @throws LogicException Always, because the link belongs to the model in between.
     */
    public function attachable(bool $isAttachable = true): static
    {
        throw new LogicException("The [{$this->attribute}] field reads records through another model, so it cannot attach them.");
    }

    /**
     * @throws LogicException Always, because the link belongs to the model in between.
     */
    public function detachable(bool $isDetachable = true): static
    {
        throw new LogicException("The [{$this->attribute}] field reads records through another model, so it cannot detach them.");
    }

    /**
     * Get the related records of one parent, through the related resource's query, so its scoping applies.
     *
     * The relationship's own query is a subquery, because its join would make column names ambiguous.
     *
     * @return Builder<Model>
     */
    public function relatedQuery(Model $record): Builder
    {
        $relation = $this->throughRelation($record);
        $relatedKey = $relation->getRelated()->getQualifiedKeyName();

        return $this->relatedResource()->query()->whereIn($relatedKey, $relation->getQuery()->clone()->reorder()->select($relatedKey));
    }

    protected function throughRelationClass(): string
    {
        return HasManyThroughRelation::class;
    }
}
