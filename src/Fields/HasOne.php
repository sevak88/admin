<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne as HasOneRelation;

/**
 * The one related record of a parent, shown in its own section on the detail page, such as a user's profile.
 *
 * It is never written. The record loads from its own route and is edited on
 * the related resource's own pages, so its policy and validation apply.
 */
class HasOne extends Field
{
    use ShowsRelatedRecords;

    public function component(): string
    {
        return 'has-one';
    }

    /**
     * Get the related record, or null.
     *
     * The relationship finds it, so constraints such as `latestOfMany()` apply,
     * then the related resource's query must contain it, so its scoping applies too.
     */
    public function relatedRecord(Model $record): ?Model
    {
        $candidate = $this->relation($record)->getQuery()->first();

        if ($candidate === null) {
            return null;
        }

        return $this->relatedResource()->query()->whereKey($candidate->getKey())->first();
    }

    /**
     * Whether the parent has a related record at all, even one outside the related resource's scope.
     *
     * The Create button is hidden then, so nobody adds a second record by mistake.
     */
    public function hasRelatedRecord(Model $record): bool
    {
        return $this->relation($record)->getQuery()->exists();
    }

    /**
     * `panel` puts the record in its own section on the detail page. `inverse` names the related
     * resource's BelongsTo field for this relationship, so its create form can start with the parent chosen.
     */
    public function meta(): array
    {
        return [
            'panel' => true,
            'resource' => $this->relatedResource()::uriKey(),
            'inverse' => $this->inverseAttribute(),
        ];
    }

    protected function relationClass(): string
    {
        return HasOneRelation::class;
    }
}
