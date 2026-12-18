<?php

namespace WebtopUs\Admin\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Users\Impersonation;

/**
 * Takes snapshots of a record's audited fields and writes what changed between two of them.
 *
 * Every method does nothing for a resource without Resource::audit(), so
 * unaudited resources pay no extra queries.
 *
 * @phpstan-type Snapshot array<string, array{label: string, value: mixed, display: mixed, masked: bool}>
 */
final class AuditRecorder
{
    /**
     * Read the audited fields' values, or null when the resource is not audited.
     *
     * A masked field keeps only a fingerprint, to tell whether it changed: its
     * value is never stored. Fields that mask their value, such as passwords,
     * and fields hidden from the detail page are masked.
     *
     * @return Snapshot|null
     */
    public static function snapshot(AdminResource $resource, ?Model $record): ?array
    {
        $audit = $resource->audit();

        if ($audit === null || $record === null) {
            return null;
        }

        $snapshot = [];

        foreach ($audit->fieldsFor($resource) as $field) {
            $value = $field->auditValue($record);
            $isMasked = $field->masksAuditValue() || ! $field->isVisibleOn(FieldContext::Detail);

            $snapshot[$field->attribute] = [
                'label' => $field->label,
                'value' => $isMasked ? self::fingerprint($value) : $value,
                'display' => $isMasked ? null : $field->resolveLabel($record),
                'masked' => $isMasked,
            ];
        }

        return $snapshot;
    }

    /**
     * Write an entry for an event, with the fields that differ between the snapshots.
     *
     * An edit that changed nothing writes nothing. An action is always written, because running it is the event.
     * While a super admin is logged in as the acting admin, the entry's meta names them as `impersonator`.
     *
     * @param  Snapshot|null  $before  Null for a new record
     * @param  Snapshot|null  $after  Null for a deleted record
     * @param  array<string, mixed>  $meta
     * @param  Authenticatable|null  $user  Who did it, when not the current admin, such as an action that logged in as someone else
     */
    public static function record(
        AdminResource $resource,
        Model $record,
        AuditEvent $event,
        ?array $before,
        ?array $after,
        ?string $action = null,
        array $meta = [],
        ?Authenticatable $user = null,
    ): ?AdminAuditLog {
        $audit = $resource->audit();

        if ($audit === null || ! $audit->records($event)) {
            return null;
        }

        $changes = self::changes($before ?? [], $after ?? []);

        if ($changes === [] && $event === AuditEvent::Updated) {
            return null;
        }

        $currentUser = auth()->user();
        $impersonator = Impersonation::impersonator();

        if ($impersonator !== null && $currentUser !== null && ($user === null || $user->getAuthIdentifier() === $currentUser->getAuthIdentifier())) {
            $meta = [...$meta, 'impersonator' => $impersonator];
        }

        $user ??= $currentUser;
        $userName = $user instanceof Model ? ($user->getAttribute('name') ?? $user->getAttribute('email')) : null;

        return AdminAuditLog::query()->create([
            'resource' => $resource::uriKey(),
            'auditable_type' => $record->getMorphClass(),
            'auditable_id' => (string) $record->getKey(),
            'event' => $event->value,
            'action' => $action,
            'user_id' => $user === null ? null : (string) $user->getAuthIdentifier(),
            'user_name' => is_scalar($userName) ? (string) $userName : null,
            'changes' => $changes,
            'meta' => $meta === [] ? null : $meta,
            'ip_address' => $audit->storesIpAddress() ? request()->ip() : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  Snapshot  $before
     * @param  Snapshot  $after
     * @return array<string, array<string, mixed>>
     */
    private static function changes(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $attribute) {
            $old = $before[$attribute] ?? null;
            $new = $after[$attribute] ?? null;

            if (self::isEmpty($old['value'] ?? null) && self::isEmpty($new['value'] ?? null)) {
                continue;
            }

            if (json_encode($old['value'] ?? null) === json_encode($new['value'] ?? null)) {
                continue;
            }

            $label = $new['label'] ?? $old['label'] ?? $attribute;

            if (($old['masked'] ?? false) || ($new['masked'] ?? false)) {
                $changes[$attribute] = ['label' => $label, 'masked' => true];

                continue;
            }

            $changes[$attribute] = [
                'label' => $label,
                'old' => $old['value'] ?? null,
                'new' => $new['value'] ?? null,
                'old_label' => $old['display'] ?? null,
                'new_label' => $new['display'] ?? null,
            ];
        }

        return $changes;
    }

    /**
     * Null, an empty string, an empty list, and a translation map with no text all count as no value.
     */
    private static function isEmpty(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, fn (mixed $item): bool => ! self::isEmpty($item)) === [];
        }

        return $value === null || $value === '';
    }

    private static function fingerprint(mixed $value): ?string
    {
        return self::isEmpty($value) ? null : hash('sha256', (string) json_encode($value));
    }
}
