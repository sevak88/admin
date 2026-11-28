<script setup lang="ts">
import { computed } from 'vue';
import AppCheckbox from '@/components/AppCheckbox.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

interface Permission {
    key: string;
    ability: string;
    label: string;
}

interface PermissionGroup {
    key: string;
    label: string;
    icon: string | null;
    permissions: Permission[];
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>();

/** The key of the group holding permissions that belong to no resource, such as the file library. */
const GLOBAL_GROUP = 'global';

const groups = computed(() => (props.field.meta.groups as PermissionGroup[] | undefined) ?? []);
const resourceGroups = computed(() => groups.value.filter((group) => group.key !== GLOBAL_GROUP));
const globalPermissions = computed(() => groups.value.find((group) => group.key === GLOBAL_GROUP)?.permissions ?? []);
const abilityLabels = computed(() => (props.field.meta.abilities as Record<string, string> | undefined) ?? {});
const grantable = computed(() => new Set((props.field.meta.grantable as string[] | undefined) ?? []));
const chosen = computed(() => new Set(Array.isArray(props.modelValue) ? (props.modelValue as string[]) : []));
const allPermissions = computed(() => groups.value.flatMap((group) => group.permissions));

/** Only abilities some resource offers get a column, so a grid without soft deletes has no restore column. */
const columns = computed(() =>
    Object.keys(abilityLabels.value).filter((ability) => resourceGroups.value.some((group) => group.permissions.some((permission) => permission.ability === ability))),
);

const chosenPermissions = computed(() => allPermissions.value.filter((permission) => chosen.value.has(permission.key)));

/** Each group with the permissions the role has, for the detail page. */
const chosenGroups = computed(() =>
    groups.value
        .map((group) => ({ ...group, permissions: group.permissions.filter((permission) => chosen.value.has(permission.key)) }))
        .filter((group) => group.permissions.length > 0),
);

function permissionFor(group: PermissionGroup, ability: string): Permission | undefined {
    return group.permissions.find((permission) => permission.ability === ability);
}

/**
 * An admin can remove any permission, but only add the ones their own roles have, as the server checks.
 */
function isEditable(permission: Permission): boolean {
    return !props.field.readonly && (grantable.value.has(permission.key) || chosen.value.has(permission.key));
}

function setPermissions(permissions: Permission[], isChosen: boolean): void {
    const next = new Set(chosen.value);

    for (const permission of permissions) {
        if (isChosen && !grantable.value.has(permission.key)) {
            continue;
        }

        if (isChosen) {
            next.add(permission.key);
        } else {
            next.delete(permission.key);
        }
    }

    emit(
        'update:modelValue',
        allPermissions.value.map((permission) => permission.key).filter((key) => next.has(key)),
    );
}

function columnPermissions(ability: string): Permission[] {
    return resourceGroups.value.map((group) => permissionFor(group, ability)).filter((permission): permission is Permission => permission !== undefined);
}

/** The state of a row or column checkbox: on when every editable permission is chosen, mixed when some are. */
function groupState(permissions: Permission[]): { checked: boolean; indeterminate: boolean; disabled: boolean } {
    const editable = permissions.filter(isEditable);
    const chosenCount = editable.filter((permission) => chosen.value.has(permission.key)).length;

    return {
        checked: editable.length > 0 && chosenCount === editable.length,
        indeterminate: chosenCount > 0 && chosenCount < editable.length,
        disabled: editable.length === 0,
    };
}
</script>

<template>
    <div v-if="mode === 'form'" :id="inputId" class="space-y-4" role="group" :aria-label="field.label" :aria-describedby="describedBy" :aria-invalid="invalid || undefined">
        <div class="overflow-x-auto rounded-md border border-line" :class="{ 'border-danger': invalid }">
            <table class="w-full text-sm">
                <thead class="bg-canvas text-left text-xs font-medium text-muted">
                    <tr>
                        <th scope="col" class="px-3 py-2 font-medium">{{ t('permissions_resource') }}</th>
                        <th v-for="ability in columns" :key="ability" scope="col" class="px-3 py-2 text-center font-medium whitespace-nowrap">
                            <span class="flex flex-col items-center gap-1.5">
                                <span>{{ abilityLabels[ability] }}</span>
                                <AppCheckbox
                                    v-bind="groupState(columnPermissions(ability))"
                                    :model-value="groupState(columnPermissions(ability)).checked"
                                    :aria-label="t('permissions_all_column', { ability: abilityLabels[ability] ?? ability })"
                                    @update:model-value="setPermissions(columnPermissions(ability), $event)"
                                />
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="group in resourceGroups" :key="group.key">
                        <th scope="row" class="px-3 py-2 text-left font-normal text-ink">
                            <span class="flex items-center gap-2.5">
                                <AppCheckbox
                                    v-bind="groupState(group.permissions)"
                                    :model-value="groupState(group.permissions).checked"
                                    :aria-label="t('permissions_all_row', { name: group.label })"
                                    @update:model-value="setPermissions(group.permissions, $event)"
                                />
                                <span class="whitespace-nowrap">{{ group.label }}</span>
                            </span>
                        </th>
                        <td v-for="ability in columns" :key="ability" class="px-3 py-2 text-center">
                            <AppCheckbox
                                v-if="permissionFor(group, ability)"
                                class="align-middle"
                                :model-value="chosen.has(permissionFor(group, ability)!.key)"
                                :disabled="!isEditable(permissionFor(group, ability)!)"
                                :aria-label="`${group.label}: ${permissionFor(group, ability)!.label}`"
                                @update:model-value="setPermissions([permissionFor(group, ability)!], $event)"
                            />
                            <span v-else class="text-muted" :title="t('permissions_not_offered')">
                                <span aria-hidden="true">–</span>
                                <span class="sr-only">{{ t('permissions_not_offered') }}</span>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <fieldset v-if="globalPermissions.length > 0" class="space-y-2">
            <legend class="mb-2 text-xs font-medium text-muted">{{ t('permissions_global') }}</legend>
            <label v-for="permission in globalPermissions" :key="permission.key" class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-ink">
                <AppCheckbox
                    :model-value="chosen.has(permission.key)"
                    :disabled="!isEditable(permission)"
                    @update:model-value="setPermissions([permission], $event)"
                />
                {{ permission.label }}
            </label>
        </fieldset>
    </div>

    <span v-else-if="mode === 'index'" class="text-sm text-ink">
        {{ chosenPermissions.length === 0 ? t('permissions_none') : t('permissions_count', { count: chosenPermissions.length }) }}
    </span>

    <div v-else class="text-sm text-ink">
        <p v-if="chosenGroups.length === 0" class="text-muted">{{ t('permissions_none') }}</p>
        <dl v-else class="space-y-1.5">
            <div v-for="group in chosenGroups" :key="group.key" class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <dt class="font-medium">{{ group.label }}</dt>
                <dd class="flex flex-wrap gap-1">
                    <span v-for="permission in group.permissions" :key="permission.key" class="rounded bg-raised px-2 py-0.5 text-xs font-medium text-ink">
                        {{ permission.label }}
                    </span>
                </dd>
            </div>
        </dl>
    </div>
</template>
