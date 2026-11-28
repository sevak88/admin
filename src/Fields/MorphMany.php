<?php

namespace Sevak88\Admin\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany as MorphManyRelation;
use LogicException;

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

    /**
     * `inverse` names the related resource's MorphTo field for this relationship, and `inverse_type`
     * the URI key the create form chooses in it, so the form starts with this parent.
     */
    public function meta(): array
    {
        $inverse = $this->morphInverse();

        return [
            ...parent::meta(),
            'inverse' => $inverse['attribute'] ?? null,
            'inverse_type' => $inverse['type'] ?? null,
        ];
    }

    /**
     * The inverse is a MorphTo field, never a BelongsTo.
     */
    protected function inverseAttribute(): ?string
    {
        return $this->morphInverse()['attribute'] ?? null;
    }

    /**
     * Find the related resource's writable MorphTo field on this relationship's columns, and its type for the parent's model.
     *
     * @return array{attribute: string, type: string}|null
     */
    private function morphInverse(): ?array
    {
        if (! $this->hasParentResource()) {
            return null;
        }

        $relation = $this->morphRelation($this->parentResource()::newModel());
        $relatedModel = $this->relatedResource()::newModel();

        foreach ($this->relatedResource()->flatFields() as $field) {
            if (! $field instanceof MorphTo || ! $field->isWritableOn(FieldContext::Create)) {
                continue;
            }

            if ($field->columnsOn($relatedModel) !== ['type' => $relation->getMorphType(), 'key' => $relation->getForeignKeyName()]) {
                continue;
            }

            foreach ($field->typeResources() as $key => $resource) {
                if ($resource::model() === $this->parentResource()::model()) {
                    return ['attribute' => $field->attribute, 'type' => $key];
                }
            }
        }

        return null;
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
