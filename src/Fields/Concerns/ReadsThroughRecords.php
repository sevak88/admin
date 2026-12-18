<?php

namespace WebtopUs\Admin\Fields\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * What HasManyThrough and HasOneThrough share: related records reached through another model, which are only ever read.
 *
 * A new record would belong to the model in between, not to this parent, so
 * there is no inverse field and no Create button.
 */
trait ReadsThroughRecords
{
    /**
     * The Eloquent relationship class the model's method must return.
     *
     * @return class-string<HasOneOrManyThrough<Model, Model, Model, mixed>>
     */
    abstract protected function throughRelationClass(): string;

    /**
     * `creatable` hides the Create button.
     */
    public function meta(): array
    {
        return [...parent::meta(), 'creatable' => false];
    }

    /**
     * Check the relationship when the resource is described, so a wrong one fails early.
     *
     * @internal
     */
    public function forResource(AdminResource $resource): static
    {
        $this->throughRelation($resource::newModel());

        return parent::forResource($resource);
    }

    public function resolve(Model $record): mixed
    {
        return $record->getKey();
    }

    protected function inverseAttribute(): ?string
    {
        return null;
    }

    /**
     * @return HasOneOrManyThrough<Model, Model, Model, mixed>
     *
     * @throws LogicException When the model's method returns another kind of relationship.
     */
    private function throughRelation(Model $record): HasOneOrManyThrough
    {
        /** @var Relation<Model, Model, mixed> $relation */
        $relation = $record->{$this->attribute}();
        $expected = $this->throughRelationClass();

        if (! $relation instanceof $expected) {
            throw new LogicException("The [{$this->attribute}] method on ".$record::class.' must return a '.class_basename($expected).' relationship.');
        }

        return $relation;
    }
}
