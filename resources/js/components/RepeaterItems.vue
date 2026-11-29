<script setup lang="ts">
import { ArrowDown, ArrowUp, Minus, Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppButton from '@/components/AppButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { resolveField } from '@/fields/registry';
import { t } from '@/lib/i18n';
import type { FieldDefinition, FieldProps } from '@/types';

type RepeaterItem = Record<string, unknown>;

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: RepeaterItem[] | null] }>();
const route = useRoute();

const subFields = computed(() => (props.field.meta.fields as FieldDefinition[] | undefined) ?? []);
const formSubFields = computed(() => subFields.value.filter((subField) => subField.meta.hidden_input !== true));
const detailSubFields = computed(() => subFields.value.filter((subField) => subField.visibility.detail));
const itemLabelAttribute = computed(() => (props.field.meta.item_label as string | null | undefined) ?? null);
const maxItems = computed(() => (props.field.meta.max_items as number | null | undefined) ?? null);
/**
 * A working copy, because props only change when the form re-renders, so two updates in one tick would
 * otherwise both start from the old list and the first would be lost.
 */
const items = ref<RepeaterItem[]>([]);

watch(
    () => props.modelValue,
    (value) => {
        items.value = Array.isArray(value) ? (value as RepeaterItem[]) : [];
    },
    { immediate: true },
);
const isEditable = computed(() => !props.field.readonly);
const hasRoomForItem = computed(() => maxItems.value === null || items.value.length < maxItems.value);
const formContext = computed(() => (route.params.id ? 'update' : 'create'));
const baseId = computed(() => props.inputId ?? `repeater-${props.field.attribute}`);

/**
 * Keys only live in the browser, so moving an item keeps its inputs, and nothing extra is sent to the server.
 *
 * Keys are rebuilt only when the list arrives from outside, such as a loaded record, which is when
 * `meta.collapsed` closes every item. Items added here get their key first, so they start open.
 */
let nextKey = 0;
const keys = ref<number[]>([]);

/**
 * Collapsed items, by key, so collapsing follows an item when it moves. Bodies use v-show, so inputs keep their state.
 */
const collapsedKeys = ref(new Set<number>());

watch(
    () => items.value.length,
    (length) => {
        if (keys.value.length !== length) {
            keys.value = Array.from({ length }, () => nextKey++);
            collapsedKeys.value = props.field.meta.collapsed === true ? new Set(keys.value) : new Set();
        }
    },
    { immediate: true },
);

const isCollapsed = (index: number): boolean => collapsedKeys.value.has(keys.value[index]);
const collapsedCount = computed(() => keys.value.filter((key) => collapsedKeys.value.has(key)).length);

function setCollapsed(index: number, isNowCollapsed: boolean): void {
    const next = new Set(collapsedKeys.value);

    if (isNowCollapsed) {
        next.add(keys.value[index]);
    } else {
        next.delete(keys.value[index]);
    }

    collapsedKeys.value = next;
}

function setAllCollapsed(isNowCollapsed: boolean): void {
    collapsedKeys.value = isNowCollapsed ? new Set(keys.value) : new Set();
}

function itemHasErrors(index: number): boolean {
    return Object.keys(props.errors ?? {}).some((key) => key === String(index) || key.startsWith(`${index}.`));
}

/**
 * A failed save opens every item with errors, so their messages show and error links can focus them.
 */
watch(
    () => props.errors,
    () => {
        items.value.forEach((_, index) => {
            if (itemHasErrors(index)) {
                setCollapsed(index, false);
            }
        });
    },
);

const pendingRemoval = ref<number | null>(null);
const announcement = ref('');

function itemTitle(item: RepeaterItem, index: number): string {
    const value = itemLabelAttribute.value ? item[itemLabelAttribute.value] : null;

    if ((typeof value === 'string' && value.trim() !== '') || typeof value === 'number') {
        return String(value);
    }

    return t('repeater_item', { number: index + 1 });
}

function blankItem(): RepeaterItem {
    return Object.fromEntries(
        subFields.value.map((subField) => [subField.attribute, Array.isArray(subField.default) ? [...subField.default] : (subField.default ?? null)]),
    );
}

/**
 * An empty list is sent as null, so a language without items falls back to the main one.
 */
function emitItems(nextItems: RepeaterItem[]): void {
    items.value = nextItems;
    emit('update:modelValue', nextItems.length === 0 ? null : nextItems);
}

function subFieldId(index: number, subField: FieldDefinition): string {
    return `${baseId.value}.${index}.${subField.attribute}`;
}

/**
 * A sub-field shows its own errors and those of its items, such as `0.tags.1` from a multiple select.
 */
function subFieldErrors(index: number, subField: FieldDefinition): string[] | undefined {
    const key = `${index}.${subField.attribute}`;
    const messages = Object.entries(props.errors ?? {})
        .filter(([errorKey]) => errorKey === key || errorKey.startsWith(`${key}.`))
        .flatMap(([, errorMessages]) => errorMessages);

    return messages.length > 0 ? messages : undefined;
}

function isMarkedRequired(subField: FieldDefinition): boolean {
    return subField.required?.[formContext.value] ?? false;
}

function updateSubField(index: number, attribute: string, value: unknown): void {
    emitItems(items.value.map((item, itemIndex) => (itemIndex === index ? { ...item, [attribute]: value } : item)));
}

async function addItem(): Promise<void> {
    const index = items.value.length;

    keys.value = [...keys.value, nextKey++];
    emitItems([...items.value, blankItem()]);

    await nextTick();

    const firstSubField = formSubFields.value[0];

    if (firstSubField) {
        document.getElementById(subFieldId(index, firstSubField))?.focus();
    }
}

/**
 * Focus follows the item, and moves to the other arrow once the item reaches an end.
 */
async function moveItem(index: number, offset: -1 | 1): Promise<void> {
    const target = index + offset;

    if (target < 0 || target >= items.value.length) {
        return;
    }

    const nextItems = [...items.value];
    const nextKeys = [...keys.value];

    [nextItems[index], nextItems[target]] = [nextItems[target], nextItems[index]];
    [nextKeys[index], nextKeys[target]] = [nextKeys[target], nextKeys[index]];

    keys.value = nextKeys;
    emitItems(nextItems);
    announcement.value = t('repeater_moved', { item: itemTitle(nextItems[target], target), position: target + 1 });

    await nextTick();

    const isAtEnd = offset === -1 ? target === 0 : target === nextItems.length - 1;
    const direction = isAtEnd ? (offset === -1 ? 'down' : 'up') : offset === -1 ? 'up' : 'down';

    document.getElementById(`${baseId.value}.${target}.move-${direction}`)?.focus();
}

async function removeItem(): Promise<void> {
    const index = pendingRemoval.value;

    pendingRemoval.value = null;

    if (index === null) {
        return;
    }

    keys.value = keys.value.filter((_, keyIndex) => keyIndex !== index);
    emitItems(items.value.filter((_, itemIndex) => itemIndex !== index));

    await nextTick();

    const nextFocus = Math.min(index, items.value.length - 1);

    (document.getElementById(nextFocus >= 0 ? `${baseId.value}.${nextFocus}.heading` : `${baseId.value}.add`) ?? document.getElementById(baseId.value))?.focus();
}

const pendingRemovalTitle = computed(() =>
    pendingRemoval.value === null || !items.value[pendingRemoval.value] ? '' : itemTitle(items.value[pendingRemoval.value], pendingRemoval.value),
);

const toolbarButtonClasses =
    'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-muted hover:bg-raised hover:text-ink disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent';

const iconButtonClasses =
    'inline-flex rounded-md p-1.5 text-muted hover:bg-raised hover:text-ink disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent';
</script>

<template>
    <div v-if="mode === 'detail'">
        <span v-if="items.length === 0" class="text-muted">{{ t('empty') }}</span>
        <ol v-else class="flex flex-col gap-2">
            <li v-for="(item, index) in items" :key="index" class="rounded-md border border-line px-3 py-2.5">
                <p class="text-xs font-medium text-muted">{{ itemTitle(item, index) }}</p>
                <dl class="mt-1.5 flex flex-col gap-1.5">
                    <div v-for="subField in detailSubFields" :key="subField.attribute" class="grid gap-0.5 sm:grid-cols-[9rem_1fr] sm:gap-3">
                        <dt class="text-muted">{{ subField.label }}</dt>
                        <dd class="min-w-0 break-words">
                            <component :is="resolveField(subField.component)" :field="subField" mode="detail" :model-value="item[subField.attribute]" />
                        </dd>
                    </div>
                </dl>
            </li>
        </ol>
    </div>

    <div
        v-else
        :id="baseId"
        role="group"
        :aria-label="field.label"
        :aria-describedby="describedBy"
        tabindex="-1"
        class="flex flex-col gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-accent"
        :class="{ 'outline outline-danger': invalid && items.length === 0 }"
    >
        <div v-if="items.length > 1" class="flex justify-end gap-1">
            <button type="button" :class="toolbarButtonClasses" :disabled="collapsedCount === 0" data-repeater-expand-all @click="setAllCollapsed(false)">
                <Plus class="size-3.5" aria-hidden="true" />
                {{ t('repeater_expand_all') }}
            </button>
            <button type="button" :class="toolbarButtonClasses" :disabled="collapsedCount === items.length" data-repeater-collapse-all @click="setAllCollapsed(true)">
                <Minus class="size-3.5" aria-hidden="true" />
                {{ t('repeater_collapse_all') }}
            </button>
        </div>

        <p v-if="items.length === 0" class="rounded-md border border-dashed border-line px-4 py-3 text-sm text-muted">{{ t('repeater_no_items') }}</p>

        <div
            v-for="(item, index) in items"
            :key="keys[index]"
            role="group"
            :aria-labelledby="`${baseId}.${index}.heading`"
            class="rounded-md border border-line bg-surface"
            :class="{ 'border-danger': errors?.[String(index)] }"
            :data-repeater-item="index"
            @admin-reveal="setCollapsed(index, false)"
        >
            <div class="flex items-center gap-2 rounded-t-md bg-raised px-2 py-1.5" :class="isCollapsed(index) ? 'rounded-b-md' : 'border-b border-line'">
                <button
                    type="button"
                    :class="iconButtonClasses"
                    :aria-expanded="!isCollapsed(index)"
                    :aria-controls="`${baseId}.${index}.body`"
                    :aria-label="t(isCollapsed(index) ? 'repeater_expand' : 'repeater_collapse', { item: itemTitle(item, index) })"
                    :title="t(isCollapsed(index) ? 'repeater_expand' : 'repeater_collapse', { item: itemTitle(item, index) })"
                    data-repeater-toggle
                    @click="setCollapsed(index, !isCollapsed(index))"
                >
                    <Plus v-if="isCollapsed(index)" class="size-4" aria-hidden="true" />
                    <Minus v-else class="size-4" aria-hidden="true" />
                </button>
                <h3 :id="`${baseId}.${index}.heading`" tabindex="-1" class="min-w-0 flex-1 truncate text-sm font-medium focus-visible:outline-none">
                    {{ itemTitle(item, index) }}
                </h3>
                <span v-if="isCollapsed(index) && itemHasErrors(index)" class="flex items-center gap-1.5 text-xs font-medium text-danger" data-repeater-item-errors>
                    <span class="size-1.5 rounded-full bg-danger" aria-hidden="true" />
                    {{ t('repeater_item_has_errors') }}
                </span>
                <template v-if="isEditable">
                    <button
                        :id="`${baseId}.${index}.move-up`"
                        type="button"
                        :class="iconButtonClasses"
                        :disabled="index === 0"
                        :aria-label="t('repeater_move_up', { item: itemTitle(item, index) })"
                        :title="t('repeater_move_up', { item: itemTitle(item, index) })"
                        @click="moveItem(index, -1)"
                    >
                        <ArrowUp class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        :id="`${baseId}.${index}.move-down`"
                        type="button"
                        :class="iconButtonClasses"
                        :disabled="index === items.length - 1"
                        :aria-label="t('repeater_move_down', { item: itemTitle(item, index) })"
                        :title="t('repeater_move_down', { item: itemTitle(item, index) })"
                        @click="moveItem(index, 1)"
                    >
                        <ArrowDown class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        :class="[iconButtonClasses, 'hover:text-danger']"
                        :aria-label="t('repeater_remove', { item: itemTitle(item, index) })"
                        :title="t('repeater_remove', { item: itemTitle(item, index) })"
                        data-repeater-remove
                        @click="pendingRemoval = index"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                    </button>
                </template>
            </div>

            <div v-show="!isCollapsed(index)" :id="`${baseId}.${index}.body`" class="flex flex-col gap-4 p-3 sm:p-4">
                <p v-if="errors?.[String(index)]" role="alert" class="text-sm text-danger">{{ errors[String(index)][0] }}</p>
                <div v-for="subField in formSubFields" :key="subField.attribute">
                    <label :for="subFieldId(index, subField)" class="text-sm font-medium">
                        {{ subField.label }}
                        <template v-if="isMarkedRequired(subField)">
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </template>
                    </label>
                    <div class="mt-1.5">
                        <component
                            :is="resolveField(subField.component)"
                            :model-value="item[subField.attribute]"
                            :field="field.readonly ? { ...subField, readonly: true } : subField"
                            mode="form"
                            :form-values="item"
                            :locale="locale"
                            :input-id="subFieldId(index, subField)"
                            :described-by="subFieldErrors(index, subField) ? `error-${subFieldId(index, subField)}` : subField.help ? `help-${subFieldId(index, subField)}` : undefined"
                            :invalid="Boolean(subFieldErrors(index, subField))"
                            @update:model-value="updateSubField(index, subField.attribute, $event)"
                        />
                    </div>
                    <p v-if="subFieldErrors(index, subField)" :id="`error-${subFieldId(index, subField)}`" class="mt-1 text-sm text-danger">
                        {{ subFieldErrors(index, subField)?.[0] }}
                    </p>
                    <p v-else-if="subField.help" :id="`help-${subFieldId(index, subField)}`" class="mt-1 text-sm text-muted">{{ subField.help }}</p>
                </div>
            </div>
        </div>

        <div v-if="isEditable">
            <AppButton v-if="hasRoomForItem" :id="`${baseId}.add`" data-repeater-add @click="addItem">
                <Plus class="size-4" aria-hidden="true" />
                {{ t('repeater_add_item') }}
            </AppButton>
            <p v-else class="text-sm text-muted">{{ t('repeater_max_items', { count: maxItems ?? 0 }) }}</p>
        </div>

        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <ConfirmDialog
            :open="pendingRemoval !== null"
            :title="t('repeater_remove_heading', { item: pendingRemovalTitle })"
            :confirm-label="t('repeater_remove_confirm')"
            @cancel="pendingRemoval = null"
            @confirm="removeItem"
        >
            {{ t('repeater_remove_body') }}
        </ConfirmDialog>
    </div>
</template>
