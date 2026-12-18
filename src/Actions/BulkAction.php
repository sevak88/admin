<?php

namespace WebtopUs\Admin\Actions;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Actions\Concerns\ConfiguresAction;
use WebtopUs\Admin\RecordAction;

/**
 * A button that runs host code for the records selected on a list page.
 *
 * Declare bulk actions in Resource::bulkActions(). A list shows row checkboxes
 * only when the resource declares one. The request names the action by its key
 * and sends the selected keys, and every record is checked before the code runs.
 *
 * @phpstan-consistent-constructor
 */
class BulkAction
{
    use ConfiguresAction;

    public readonly string $key;

    protected RecordAction $ability = RecordAction::Update;

    protected bool $deletesRecords = false;

    /** @var (Closure(Collection<int, Model>, array<string, mixed>=): mixed)|null */
    protected ?Closure $handler = null;

    /**
     * @throws InvalidArgumentException When the key is not lowercase letters, digits, hyphens and underscores.
     */
    public function __construct(public readonly string $label, ?string $key = null)
    {
        $this->key = $key ?? Str::slug($label);

        if (preg_match(Action::KEY_PATTERN, $this->key) !== 1) {
            throw new InvalidArgumentException("[{$this->key}] is not a valid bulk action key. Pass a key such as `publish` as the second argument.");
        }
    }

    /**
     * Create a bulk action. The key names it in URLs and defaults to the slugged label.
     */
    public static function make(string $label, ?string $key = null): static
    {
        return new static($label, $key);
    }

    /**
     * Create the built-in action that deletes the selected records, as the delete button does for one.
     */
    public static function delete(?string $label = null): static
    {
        $action = new static($label ?? __('admin::ui.delete'), 'delete');
        $action->deletesRecords = true;
        $action->ability = RecordAction::Delete;

        return $action->icon('trash')->confirm(self::deleteConfirmation())->destructive();
    }

    private static function deleteConfirmation(): string
    {
        return __('admin::ui.bulk_delete_confirm_body');
    }

    private static function restorableDeleteConfirmation(): string
    {
        return __('admin::ui.bulk_delete_confirm_body_restorable');
    }

    /**
     * Set the code that runs. It receives the selected records, in one collection, and with fields() the entered values.
     *
     * Return an ActionResult, a Symfony response to download, or nothing for a default message.
     *
     * @param  Closure(Collection<int, Model>, array<string, mixed>=): mixed  $handler
     */
    public function handle(Closure $handler): static
    {
        $this->handler = $handler;

        return $this;
    }

    /**
     * Run the action. Subclasses override this in place of passing a callback to handle(), and read input() for the entered values.
     *
     * @param  Collection<int, Model>  $records
     *
     * @throws LogicException When the action has no handler.
     */
    public function run(Collection $records): mixed
    {
        if ($this->handler === null) {
            throw new LogicException(static::class." [{$this->key}] needs ->handle() or its own run() method.");
        }

        return $this->form() === null ? ($this->handler)($records) : ($this->handler)($records, $this->input());
    }

    /**
     * Set the policy ability every selected record needs. The default is update.
     *
     * @throws InvalidArgumentException For create, which no existing record can be checked for.
     */
    public function ability(RecordAction $ability): static
    {
        if ($ability === RecordAction::Create) {
            throw new InvalidArgumentException('A bulk action runs on existing records, so it cannot need the create ability.');
        }

        $this->ability = $ability;

        return $this;
    }

    public function requiredAbility(): RecordAction
    {
        return $this->ability;
    }

    /**
     * Whether this is the built-in delete, which the admin runs itself so field files are removed too.
     */
    public function deletesRecords(): bool
    {
        return $this->deletesRecords;
    }

    /**
     * The built-in delete runs no code of the host's.
     */
    protected function canAskForInput(): bool
    {
        return ! $this->deletesRecords;
    }

    /**
     * The confirmation text may contain :count, which the list replaces with the number selected.
     */
    protected function defaultConfirmation(): string
    {
        return __('admin::ui.bulk_action_confirm_body', ['action' => $this->label]);
    }

    /**
     * Get the definition the frontend renders a button from. The ability tells it which rows allow the action.
     *
     * @param  bool  $recordsCanBeRestored  Whether deleted records stay restorable, which changes the delete confirmation
     * @return array{key: string, label: string, icon: string|null, confirm: string|null, destructive: bool, url: null, new_tab: false, form: bool, ability: string}
     */
    public function toDefinition(bool $recordsCanBeRestored = false): array
    {
        $confirmation = $this->confirmation;

        // The built-in delete says records are gone for good, which is untrue while they can be restored.
        if ($recordsCanBeRestored && $this->deletesRecords && $confirmation === self::deleteConfirmation()) {
            $confirmation = self::restorableDeleteConfirmation();
        }

        return [
            'key' => $this->key,
            'label' => $this->label,
            'icon' => $this->icon,
            'confirm' => $confirmation,
            'destructive' => $this->destructive,
            'url' => null,
            'new_tab' => false,
            'form' => $this->form() !== null,
            'ability' => $this->ability->value,
        ];
    }
}
