<?php

namespace WebtopUs\Admin\Actions;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Actions\Concerns\ConfiguresAction;
use WebtopUs\Admin\RecordAction;

/**
 * A button that runs host code for one record, or for a resource's list as a whole.
 *
 * Declare actions in Resource::actions(). The request can only name an
 * action by its key, so the code that runs always comes from PHP. Pass a
 * callback to handle(), or extend this class and override run().
 *
 * @phpstan-consistent-constructor
 */
class Action
{
    use ConfiguresAction;

    public const KEY_PATTERN = '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/';

    public readonly string $key;

    protected bool $standalone = false;

    protected bool $opensInNewTab = false;

    protected RecordAction $ability = RecordAction::Update;

    protected ?Closure $handler = null;

    /** @var (Closure(?Model): string)|null */
    protected ?Closure $urlCallback = null;

    /** @var (Closure(Model): bool)|null */
    protected ?Closure $recordCondition = null;

    /**
     * @throws InvalidArgumentException When the key is not lowercase letters, digits, hyphens and underscores.
     */
    public function __construct(public readonly string $label, ?string $key = null)
    {
        $this->key = $key ?? Str::slug($label);

        if (preg_match(self::KEY_PATTERN, $this->key) !== 1) {
            throw new InvalidArgumentException("[{$this->key}] is not a valid action key. Pass a key such as `share` as the second argument.");
        }
    }

    /**
     * Create an action. The key names it in URLs and defaults to the slugged label.
     */
    public static function make(string $label, ?string $key = null): static
    {
        return new static($label, $key);
    }

    /**
     * Create an action that only opens a URL, worked out per record, with no request to the admin.
     *
     * @param  Closure(?Model): string  $url
     */
    public static function link(string $label, Closure $url, ?string $key = null): static
    {
        $action = new static($label, $key);
        $action->urlCallback = $url;

        return $action;
    }

    /**
     * Set the code that runs. It receives the record, or null for a standalone action.
     *
     * With fields(), it also receives the entered values: the record and the
     * values, or only the values for a standalone action.
     *
     * Return an ActionResult, a Symfony response to download, or nothing for a default message.
     *
     * @param  Closure  $handler  Gets the record, then the entered values with fields().
     */
    public function handle(Closure $handler): static
    {
        $this->handler = $handler;

        return $this;
    }

    /**
     * Run the action. Subclasses override this in place of passing a callback to handle(), and read input() for the entered values.
     *
     * @throws LogicException When the action has no handler.
     */
    public function run(?Model $record): mixed
    {
        if ($this->handler === null) {
            throw new LogicException(static::class." [{$this->key}] needs ->handle() or its own run() method.");
        }

        return match (true) {
            $this->form() === null => ($this->handler)($record),
            $this->standalone => ($this->handler)($this->input()),
            default => ($this->handler)($record, $this->input()),
        };
    }

    /**
     * Run without a record. The button shows at the top of the list, and needs the viewAny ability.
     */
    public function standalone(): static
    {
        $this->standalone = true;

        return $this;
    }

    /**
     * Open a link action in a new browser tab.
     */
    public function newTab(): static
    {
        $this->opensInNewTab = true;

        return $this;
    }

    /**
     * Set the policy ability a record action needs. The default is update.
     */
    public function ability(RecordAction $ability): static
    {
        $this->ability = $ability;

        return $this;
    }

    /**
     * Offer the action only for records the callback accepts. Checked again when it runs.
     *
     * @param  Closure(Model): bool  $callback
     */
    public function visibleWhen(Closure $callback): static
    {
        $this->recordCondition = $callback;

        return $this;
    }

    protected function defaultConfirmation(): string
    {
        return __('admin::ui.action_confirm_body', ['action' => $this->label]);
    }

    protected function canAskForInput(): bool
    {
        return ! $this->isLink();
    }

    public function isStandalone(): bool
    {
        return $this->standalone;
    }

    public function isLink(): bool
    {
        return $this->urlCallback !== null;
    }

    public function requiredAbility(): RecordAction
    {
        return $this->ability;
    }

    /**
     * Whether the action is offered for a record. Subclasses may override this in place of visibleWhen().
     */
    public function isVisibleFor(Model $record): bool
    {
        return $this->recordCondition === null || ($this->recordCondition)($record) === true;
    }

    /**
     * Get the checked URL of a link action.
     *
     * @throws InvalidArgumentException When the URL is not a path starting with /, or an http or https URL.
     */
    public function url(?Model $record): ?string
    {
        if ($this->urlCallback === null) {
            return null;
        }

        $url = ($this->urlCallback)($record);

        return self::checkedUrl($url);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function checkedUrl(string $url): string
    {
        if (preg_match('#^(https?://|/(?!/))#i', $url) !== 1) {
            throw new InvalidArgumentException("The action link [{$url}] must be a path starting with /, or an http or https URL.");
        }

        return $url;
    }

    /**
     * Get the definition the frontend renders a button from.
     *
     * @return array{key: string, label: string, icon: string|null, confirm: string|null, destructive: bool, url: string|null, new_tab: bool, form: bool}
     */
    public function toDefinition(?Model $record = null): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'icon' => $this->icon,
            'confirm' => $this->isLink() ? null : $this->confirmation,
            'destructive' => $this->destructive,
            'url' => $this->url($record),
            'new_tab' => $this->opensInNewTab,
            'form' => $this->form() !== null,
        ];
    }
}
