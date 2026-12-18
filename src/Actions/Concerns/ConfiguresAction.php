<?php

namespace WebtopUs\Admin\Actions\Concerns;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Support\IconNames;

/**
 * Options shared by record, standalone and bulk actions: the button's look,
 * the confirmation, the values it asks for, who may run it, and turning what it returned into a result.
 */
trait ConfiguresAction
{
    use AsksForInput;

    protected ?string $icon = null;

    protected ?string $confirmation = null;

    protected bool $destructive = false;

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $userCondition = null;

    /**
     * Get the question asked before running when confirm() or destructive() gave no text.
     */
    abstract protected function defaultConfirmation(): string;

    /**
     * Set the icon, by any Lucide icon name, such as `eye-off`.
     *
     * @throws InvalidArgumentException For a name that is not a Lucide icon.
     */
    public function icon(string $icon): static
    {
        $this->icon = IconNames::checked($icon);

        return $this;
    }

    /**
     * Ask the admin to confirm before the action runs. Without text, a general question is asked.
     */
    public function confirm(?string $text = null): static
    {
        $this->confirmation = $text ?? $this->defaultConfirmation();

        return $this;
    }

    /**
     * Show the action in red, and ask for confirmation, for actions that remove or overwrite something.
     */
    public function destructive(): static
    {
        $this->destructive = true;
        $this->confirmation ??= $this->defaultConfirmation();

        return $this;
    }

    /**
     * Offer the action only to admins the callback accepts. Checked again when it runs.
     *
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function canRun(Closure $callback): static
    {
        $this->userCondition = $callback;

        return $this;
    }

    public function isAvailableTo(?Authenticatable $user): bool
    {
        return $this->userCondition === null || ($user !== null && ($this->userCondition)($user) === true);
    }

    /**
     * Turn whatever run() returned into a result the frontend understands.
     *
     * @throws LogicException When run() returned anything else.
     */
    public function result(mixed $returned): ActionResult
    {
        return match (true) {
            $returned instanceof ActionResult => $returned,
            $returned instanceof Response => ActionResult::download($returned),
            $returned === null => ActionResult::message(__('admin::ui.action_done', ['action' => $this->label])),
            default => throw new LogicException(static::class." [{$this->key}] returned ".get_debug_type($returned).'. Return an ActionResult, a response to download, or nothing.'),
        };
    }
}
