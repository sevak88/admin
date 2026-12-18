<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use WebtopUs\Admin\Roles\Roles;

/**
 * A role's permissions, as a grid of every resource's abilities and the global permissions.
 *
 * Values are permission names from Roles::catalogue(). Names that are no longer
 * offered, such as those of a removed resource, are left out when read and
 * dropped on save. An admin who is not a super admin can only add the
 * permissions they hold themselves.
 */
class Permissions extends Field
{
    public function component(): string
    {
        return 'permissions';
    }

    /**
     * @return array{groups: list<array{key: string, label: string, icon: string|null, permissions: list<array{key: string, ability: string, label: string}>}>, abilities: array<string, string>, grantable: list<string>}
     */
    public function meta(): array
    {
        $abilities = [];

        foreach (Roles::ABILITIES as $ability) {
            $abilities[$ability] = __('admin::ui.permission_'.$ability);
        }

        return [
            'groups' => Roles::catalogue(),
            'abilities' => $abilities,
            'grantable' => Roles::grantableBy(Auth::user()),
        ];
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
     * @return list<string>
     */
    public function resolve(Model $record): array
    {
        $stored = $record->getAttribute($this->attribute);

        return array_values(array_intersect(Roles::permissionNames(), is_array($stored) ? $stored : []));
    }

    public function fill(Model $record, mixed $value): void
    {
        $chosen = array_filter(is_array($value) ? $value : [], fn (mixed $permission): bool => is_string($permission));

        $record->setAttribute($this->attribute, array_values(array_intersect(Roles::permissionNames(), $chosen)));
    }

    public function exportValue(Model $record): string
    {
        return implode(', ', $this->resolve($record));
    }

    /**
     * Each name must be offered, and each one added must be the admin's to give.
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        return [
            ...parent::rulesFor($context, $record),
            function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (! is_array($value)) {
                    return;
                }

                $offered = Roles::permissionNames();
                $stored = $record === null ? [] : $this->resolve($record);
                $grantable = Roles::grantableBy(Auth::user());

                foreach ($value as $permission) {
                    if (! is_string($permission) || ! in_array($permission, $offered, true)) {
                        $fail(__('validation.in', ['attribute' => $this->label]));

                        return;
                    }

                    if (! in_array($permission, $stored, true) && ! in_array($permission, $grantable, true)) {
                        $fail(__('admin::ui.permission_not_yours'));

                        return;
                    }
                }
            },
        ];
    }

    protected function typeRules(): array
    {
        return ['array'];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }
}
