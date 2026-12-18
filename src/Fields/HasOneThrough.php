<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneThrough as HasOneThroughRelation;
use WebtopUs\Admin\Fields\Concerns\ReadsThroughRecords;

/**
 * The one record related through another model, such as a mechanic's car owner through the car.
 *
 * It shows like HasOne, and is read only.
 */
class HasOneThrough extends HasOne
{
    use ReadsThroughRecords;

    public function component(): string
    {
        return 'has-one-through';
    }

    /**
     * Get the related record, or null. The relationship selects only its own columns, so a key of the model in between is never read.
     */
    public function relatedRecord(Model $record): ?Model
    {
        $candidate = $this->throughRelation($record)->first();

        return $candidate === null ? null : $this->relatedResource()->query()->whereKey($candidate->getKey())->first();
    }

    public function hasRelatedRecord(Model $record): bool
    {
        return $this->throughRelation($record)->getQuery()->exists();
    }

    protected function throughRelationClass(): string
    {
        return HasOneThroughRelation::class;
    }
}
