<?php

namespace WebtopUs\Admin\Fields\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use LogicException;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\MorphTo;

/**
 * What MorphMany and MorphOne share: the related resource's MorphTo field is the inverse, so its create form starts with this parent.
 */
trait FindsMorphInverse
{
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

        $relation = $this->relation($this->parentResource()::newModel());

        if (! $relation instanceof MorphOneOrMany) {
            throw new LogicException("The [{$this->attribute}] method must return a polymorphic relationship.");
        }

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
}
