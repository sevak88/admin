<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * What HasMany and HasOne share: a related resource, the parent resource that
 * lists the field, and a panel on the detail page that is never written.
 *
 * The parent's key and title are the field's value, so a Create button can
 * start the related form with the parent chosen.
 */
trait ShowsRelatedRecords
{
    /** @var class-string<AdminResource>|null */
    private ?string $relatedResource = null;

    private ?AdminResource $parentResource = null;

    /**
     * The Eloquent relationship class the model's method must return, such as HasMany.
     *
     * @return class-string<HasOneOrMany<Model, Model, mixed>>
     */
    abstract protected function relationClass(): string;

    /**
     * Set the resource for the related model. The attribute is the relationship name.
     *
     * @param  class-string<AdminResource>  $relatedResource
     */
    public function resource(string $relatedResource): static
    {
        $this->relatedResource = $relatedResource;

        return $this;
    }

    public function relatedResource(): AdminResource
    {
        if ($this->relatedResource === null) {
            throw new LogicException("The [{$this->attribute}] field needs ->resource(ExampleResource::class).");
        }

        return app($this->relatedResource);
    }

    public function parentResource(): AdminResource
    {
        if ($this->parentResource === null) {
            throw new LogicException("The [{$this->attribute}] field is not listed by a resource.");
        }

        return $this->parentResource;
    }

    /**
     * Whether a resource lists this field yet, which forResource() sets.
     */
    protected function hasParentResource(): bool
    {
        return $this->parentResource !== null;
    }

    /**
     * @internal
     */
    public function forResource(AdminResource $resource): static
    {
        $this->parentResource = $resource;

        return $this;
    }

    /**
     * Related records are shown on the detail page only, never in a list or a form.
     */
    public function isVisibleOn(FieldContext $context): bool
    {
        return $context === FieldContext::Detail && parent::isVisibleOn($context);
    }

    public function isWritableOn(FieldContext $context): bool
    {
        return false;
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * The parent's key, which the create button passes to the related form.
     */
    public function resolve(Model $record): mixed
    {
        return $this->relation($record)->getParentKey();
    }

    /**
     * The parent's title, which the related create form shows for the parent it starts with.
     */
    public function resolveLabel(Model $record): string
    {
        return $this->parentResource === null ? '' : (string) $this->parentResource->title($record);
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Related records point at a real parent record.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Related records are never a list column.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * The related records are records of their own, not a value of this record.
     */
    public function isExportable(): bool
    {
        return false;
    }

    /**
     * Never copied to a duplicate.
     */
    public function isDuplicable(): bool
    {
        return false;
    }

    /**
     * Related records change on their own pages, so the parent's audit log does not record them.
     */
    public function isAuditable(): bool
    {
        return false;
    }

    /**
     * Find the related resource's BelongsTo field whose foreign key is this relationship's foreign key.
     */
    protected function inverseAttribute(): ?string
    {
        if ($this->parentResource === null) {
            return null;
        }

        $foreignKey = $this->relation($this->parentResource::newModel())->getForeignKeyName();
        $relatedResource = $this->relatedResource();
        $relatedModel = $relatedResource::newModel();

        foreach ($relatedResource->flatFields() as $field) {
            if (! $field instanceof BelongsTo || ! $field->isWritableOn(FieldContext::Create)) {
                continue;
            }

            $inverse = $relatedModel->{$field->relationship()}();

            if ($inverse instanceof BelongsToRelation && $inverse->getForeignKeyName() === $foreignKey) {
                return $field->attribute;
            }
        }

        return null;
    }

    /**
     * @return HasOneOrMany<Model, Model, mixed>
     *
     * @throws LogicException When the model's method returns another kind of relationship.
     */
    protected function relation(Model $record): HasOneOrMany
    {
        $relation = $record->{$this->attribute}();
        $expected = $this->relationClass();

        if (! $relation instanceof $expected) {
            throw new LogicException("The [{$this->attribute}] method on ".$record::class.' must return a '.class_basename($expected).' relationship.');
        }

        return $relation;
    }
}
