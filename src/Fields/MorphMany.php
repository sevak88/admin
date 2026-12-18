<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany as MorphManyRelation;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\FindsMorphInverse;

/**
 * A list of the related records on the detail page, through a polymorphic relationship, such as an article's comments.
 *
 * It works like HasMany, and every query also matches the morph type column,
 * so a post's comments never include a category's comments with the same key.
 * The related resource's MorphTo field for this relationship is the inverse,
 * so its create form starts with the type and the parent chosen.
 */
class MorphMany extends HasMany
{
    use FindsMorphInverse;

    public function component(): string
    {
        return 'morph-many';
    }

    /**
     * Point a related record at a parent, setting both columns, or at no parent with null, clearing both.
     */
    public function assignParent(Model $related, ?Model $parent): void
    {
        $relation = $this->morphRelation($parent ?? $this->parentResource()::newModel());

        $related->setAttribute($relation->getForeignKeyName(), $parent === null ? null : $relation->getParentKey());
        $related->setAttribute($relation->getMorphType(), $parent === null ? null : $relation->getMorphClass());
        $related->save();
    }

    /**
     * Get the related records that could be added: in the related resource's scope, and not already this parent's.
     *
     * A record of a parent of another type, with the same key, is not this parent's.
     *
     * @return Builder<Model>
     */
    public function attachableQuery(Model $parent): Builder
    {
        $relation = $this->morphRelation($parent);

        return $this->relatedResource()->query()->where(function (Builder $query) use ($relation): void {
            $query->whereNull($relation->getQualifiedForeignKeyName())
                ->orWhere($relation->getQualifiedForeignKeyName(), '!=', $relation->getParentKey())
                ->orWhereNull($relation->getQualifiedMorphType())
                ->orWhere($relation->getQualifiedMorphType(), '!=', $relation->getMorphClass());
        });
    }

    /**
     * Get the parent a related record belongs to now, when it is a parent of this field's type.
     */
    public function currentParent(Model $related): ?Model
    {
        $relation = $this->morphRelation($this->parentResource()::newModel());

        if ($related->getAttribute($relation->getMorphType()) !== $relation->getMorphClass()) {
            return null;
        }

        return parent::currentParent($related);
    }

    /**
     * Get the related records of one parent: its key and its morph type, through the related resource's query.
     *
     * @return Builder<Model>
     */
    public function relatedQuery(Model $record): Builder
    {
        $relation = $this->morphRelation($record);

        return parent::relatedQuery($record)->where($relation->getQualifiedMorphType(), $relation->getMorphClass());
    }

    protected function relationClass(): string
    {
        return MorphManyRelation::class;
    }

    /**
     * @return MorphManyRelation<Model, Model>
     *
     * @throws LogicException When the model's method returns another kind of relationship.
     */
    private function morphRelation(Model $record): MorphManyRelation
    {
        $relation = $this->relation($record);

        if (! $relation instanceof MorphManyRelation) {
            throw new LogicException("The [{$this->attribute}] method on ".$record::class.' must return a MorphMany relationship.');
        }

        return $relation;
    }
}
