<?php

namespace WebtopUs\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A role for admin.roles: a name, a list of permissions, and whether it grants everything.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_super
 * @property array<array-key, mixed>|null $permissions Permission names, as stored, so they are checked when read
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AdminRole extends Model
{
    protected $table = 'admin_roles';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'is_super',
        'permissions',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_super' => 'boolean',
            'permissions' => 'array',
        ];
    }

    /**
     * @return BelongsToMany<Model, $this>
     */
    public function users(): BelongsToMany
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        return $this->belongsToMany($userModel, 'admin_role_user', 'admin_role_id', 'admin_user_id');
    }

    /**
     * The permission names this role grants, without duplicates or anything that is not a string.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return array_values(array_unique(array_filter(
            $this->permissions ?? [],
            fn (mixed $permission): bool => is_string($permission) && $permission !== '',
        )));
    }
}
