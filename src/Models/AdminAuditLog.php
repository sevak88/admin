<?php

namespace WebtopUs\Admin\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One change an admin made to a record of an audited resource.
 *
 * `changes` is keyed by attribute: `{label, old, new, old_label, new_label}`, or
 * `{label, masked: true}` for a value that is never stored, such as a password.
 *
 * @property int $id
 * @property string $resource
 * @property string $auditable_type
 * @property string $auditable_id
 * @property string $event
 * @property string|null $action
 * @property string|null $user_id
 * @property string|null $user_name
 * @property array<string, array<string, mixed>> $changes
 * @property array<string, mixed>|null $meta
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
class AdminAuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'admin_audit_logs';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Entries older than admin.audit.keep_days, for `php artisan model:prune`. Nothing is pruned while it is null.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = config('admin.audit.keep_days');

        if (! is_numeric($days) || (int) $days < 1) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('created_at', '<', now()->subDays((int) $days));
    }
}
