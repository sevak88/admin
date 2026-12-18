<?php

namespace WebtopUs\Admin\Audit;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Turns on the audit log for a resource's records, and sets what it records and who reads it.
 *
 * Return one from Resource::audit(). Changes made through the admin are
 * recorded: creating, editing, inline edits, deleting, restoring, deleting
 * for good, and custom and bulk actions. Changes made by your own code
 * outside the admin are not.
 *
 * @phpstan-consistent-constructor
 */
class Audit
{
    /** @var list<string> */
    protected array $exceptAttributes = [];

    /** @var list<AuditEvent> */
    protected array $events = [AuditEvent::Created, AuditEvent::Updated, AuditEvent::Deleted, AuditEvent::Restored, AuditEvent::ForceDeleted, AuditEvent::Action, AuditEvent::Reordered];

    protected bool $storesIpAddress = true;

    /** @var (Closure(Authenticatable, Model): bool)|null */
    protected ?Closure $viewCondition = null;

    public static function make(): static
    {
        return new static;
    }

    /**
     * Never record these attributes, such as a view counter that changes on every visit.
     *
     * @param  array<int, string>  $attributes
     */
    public function except(array $attributes): static
    {
        $this->exceptAttributes = array_values($attributes);

        return $this;
    }

    /**
     * Record only these events. The default is all of them.
     */
    public function events(AuditEvent ...$events): static
    {
        $this->events = array_values(array_unique($events, SORT_REGULAR));

        return $this;
    }

    /**
     * Do not store the admin's IP address with each entry.
     */
    public function withoutIpAddress(): static
    {
        $this->storesIpAddress = false;

        return $this;
    }

    /**
     * Show a record's history only to admins the callback accepts. By default, anyone who can view the record reads it.
     *
     * @param  Closure(Authenticatable, Model): bool  $callback
     */
    public function canView(Closure $callback): static
    {
        $this->viewCondition = $callback;

        return $this;
    }

    public function records(AuditEvent $event): bool
    {
        return in_array($event, $this->events, true);
    }

    public function storesIpAddress(): bool
    {
        return $this->storesIpAddress;
    }

    /**
     * Whether the admin may read the record's history: the view ability, then canView().
     */
    public function isVisibleTo(?Authenticatable $user, AdminResource $resource, Model $record): bool
    {
        if ($user === null || ! $resource->allows(RecordAction::View, $record)) {
            return false;
        }

        return $this->viewCondition === null || ($this->viewCondition)($user, $record) === true;
    }

    /**
     * Get the fields whose values are recorded: every field with a value of its own, minus except().
     *
     * @return list<Field>
     *
     * @throws LogicException When except() names an attribute no field has.
     */
    public function fieldsFor(AdminResource $resource): array
    {
        foreach ($this->exceptAttributes as $attribute) {
            if ($resource->field($attribute) === null) {
                throw new LogicException($resource::class." leaves [{$attribute}] out of the audit log, but no field in fields() has that attribute.");
            }
        }

        return array_values(array_filter(
            $resource->flatFields(),
            fn (Field $field): bool => $field->isAuditable() && ! in_array($field->attribute, $this->exceptAttributes, true),
        ));
    }
}
