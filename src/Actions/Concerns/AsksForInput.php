<?php

namespace WebtopUs\Admin\Actions\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use WebtopUs\Admin\Actions\ActionForm;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\LayoutElement;

/**
 * Asks for values in a dialog before an action runs.
 */
trait AsksForInput
{
    protected ?ActionForm $form = null;

    protected ?Closure $fillCallback = null;

    protected bool $auditsInput = false;

    /** @var array<string, mixed> */
    private array $input = [];

    /**
     * Whether the action can ask for values at all.
     */
    abstract protected function canAskForInput(): bool;

    /**
     * Ask for these values in a dialog before the action runs.
     *
     * The handler gets them as its last argument, keyed by attribute, checked
     * and cleaned by each field and as it would store them. Sections, columns,
     * headings and notes lay out the dialog. Fields a Repeater refuses, such as
     * uploads and relationships, are refused here too.
     *
     * @param  array<int, Field|LayoutElement>  $items
     *
     * @throws LogicException When a field cannot work without a record, or the action never runs its own code.
     */
    public function fields(array $items): static
    {
        if (! $this->canAskForInput()) {
            throw new LogicException("The [{$this->key}] action runs no code of its own, so it cannot ask for values.");
        }

        $this->form = new ActionForm($items, "The [{$this->key}] action");

        return $this;
    }

    /**
     * Set the values the dialog starts with, keyed by attribute, as a model would hold them.
     *
     * The callback gets what handle() gets first: the record, the selected
     * records, or nothing for a standalone action. Fields it leaves out start
     * with their default().
     *
     * @param  Closure  $callback  Returns attribute => value.
     */
    public function fillUsing(Closure $callback): static
    {
        $this->fillCallback = $callback;

        return $this;
    }

    /**
     * Keep the submitted values in the history of each record, with the entry of the action.
     */
    public function auditData(bool $auditsInput = true): static
    {
        $this->auditsInput = $auditsInput;

        return $this;
    }

    public function form(): ?ActionForm
    {
        return $this->form;
    }

    /**
     * Get the values the admin entered, for a class that overrides run(). Empty without fields().
     *
     * @return array<string, mixed>
     */
    public function input(): array
    {
        return $this->input;
    }

    /**
     * @internal
     *
     * @param  array<string, mixed>  $input
     */
    public function withInput(array $input): static
    {
        $this->input = $input;

        return $this;
    }

    /**
     * Describe the form with the values it starts with.
     *
     * @internal
     *
     * @param  Model|Collection<int, Model>|null  $subject
     * @return array{fields: list<array<string, mixed>>, layout: list<array<string, mixed>>, values: array<string, mixed>, labels: array<string, string|array<array-key, string>>}|null
     */
    public function formDefinition(Model|Collection|null $subject): ?array
    {
        $filled = match (true) {
            $this->fillCallback === null => [],
            $subject === null => ($this->fillCallback)(),
            default => ($this->fillCallback)($subject),
        };

        return $this->form?->definition($filled);
    }

    /**
     * Describe the entered values for the history, or nothing unless auditData() asks for them.
     *
     * @internal
     *
     * @return array{input?: list<array{label: string, value: string}>}
     */
    public function auditMeta(): array
    {
        $described = $this->auditsInput && $this->form !== null ? $this->form->describe($this->input) : [];

        return $described === [] ? [] : ['input' => $described];
    }
}
