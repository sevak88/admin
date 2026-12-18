<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\HasAffixes;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * A value worked out from the record, shown on lists and the detail page and never stored.
 */
class Computed extends Field
{
    use HasAffixes;

    /** @var (Closure(Model): mixed)|null */
    private ?Closure $callback = null;

    private ?string $eagerLoadedRelationship = null;

    /**
     * Lists and the detail page draw the value as text.
     */
    public function component(): string
    {
        return 'text';
    }

    /**
     * Set how the value is worked out. The closure may type-hint the record's own model.
     *
     * @param  Closure(Model): mixed  $callback
     */
    public function using(Closure $callback): static
    {
        $this->callback = $callback;

        return $this;
    }

    /**
     * Eager load a relationship the closure reads, such as `customer` or `order.customer`, so a list runs no query per row.
     */
    public function with(string $relationship): static
    {
        $this->eagerLoadedRelationship = $relationship;

        return $this;
    }

    public function meta(): array
    {
        return $this->affixes();
    }

    /**
     * @throws LogicException When using() was never called.
     */
    public function forResource(AdminResource $resource): static
    {
        $this->callback();

        return $this;
    }

    public function relationship(): ?string
    {
        return $this->eagerLoadedRelationship;
    }

    /**
     * Get the value as text or a number, with yes or no for a boolean.
     */
    public function resolve(Model $record): string|int|float|null
    {
        $value = self::exportCell(($this->callback())($record));

        return match ($value) {
            true => (string) __('admin::ui.yes'),
            false => (string) __('admin::ui.no'),
            default => $value,
        };
    }

    /**
     * A form has nothing to write, and the value would go stale while other fields change.
     */
    public function isVisibleOn(FieldContext $context): bool
    {
        return in_array($context, [FieldContext::Index, FieldContext::Detail], true) && parent::isVisibleOn($context);
    }

    public function isWritableOn(FieldContext $context): bool
    {
        return false;
    }

    /**
     * There is no column to order by or search.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * It changes with the fields it reads, which are recorded themselves.
     */
    public function isAuditable(): bool
    {
        return false;
    }

    public function isDuplicable(): bool
    {
        return false;
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    protected function supportsRepeating(): bool
    {
        return false;
    }

    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * @return Closure(Model): mixed
     */
    private function callback(): Closure
    {
        return $this->callback ?? throw new LogicException("The [{$this->attribute}] computed field needs a closure. Call using() on it.");
    }
}
