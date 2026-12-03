<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue';
import AppButton from '@/components/AppButton.vue';
import FormLayout from '@/components/FormLayout.vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { testConditions } from '@/lib/conditions';
import { t } from '@/lib/i18n';
import { layoutNodes } from '@/lib/layout';
import type { ActionDefinition, ActionForm, FieldDefinition } from '@/types';

/**
 * Asks for an action's values before it runs, from Action::fields(). It opens when it is mounted.
 *
 * The dialog is a see-through layer that scrolls, around a panel that never clips, so dropdowns
 * and date pickers at the bottom of a short form open over its edge.
 */
const props = defineProps<{
    action: ActionDefinition;
    uriKey: string;
    recordId: string | number | null;
    recordIds: (string | number)[] | null;
    /** The confirm() text, shown above the fields. */
    description: string | null;
    busy: boolean;
    /** Errors of the last run, by field. */
    errors: Readonly<Record<string, string[]>>;
    /** A message of the last run that belongs to no field. */
    message: string | null;
}>();

const emit = defineEmits<{ submit: [values: Record<string, unknown>]; cancel: [] }>();

const dialog = ref<HTMLDialogElement>();
const form = ref<ActionForm | null>(null);
const values = ref<Record<string, unknown>>({});
const loadError = ref<string | null>(null);
const baseId = useId();

const conditions = computed(() => testConditions(form.value?.fields ?? [], values.value));
const fields = computed(() => (form.value?.fields ?? []).filter((field) => !conditions.value.hidden.has(field.attribute) && field.meta.hidden_input !== true));
const nodes = computed(() => (form.value ? layoutNodes({ fields: form.value.fields, layout: form.value.layout }, fields.value, conditions.value.passes) : []));

const inputId = (attribute: string): string => `${baseId}-${attribute}`;

/** A field's own errors, and those of its items unless it shows them itself. */
function fieldErrors(field: FieldDefinition): string[] | undefined {
    const direct = props.errors[field.attribute];

    if (direct || field.meta.owns_item_errors) {
        return direct;
    }

    const items = Object.entries(props.errors)
        .filter(([key]) => key.startsWith(`${field.attribute}.`))
        .flatMap(([, messages]) => messages);

    return items.length > 0 ? items : undefined;
}

function nestedErrors(field: FieldDefinition): Record<string, string[]> {
    const prefix = `${field.attribute}.`;

    return Object.fromEntries(
        Object.entries(props.errors)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, messages]) => [key.slice(prefix.length), messages]),
    );
}

async function focusFirst(): Promise<void> {
    await nextTick();

    const first = fields.value[0];

    if (first) {
        document.getElementById(inputId(first.attribute))?.focus();
    }
}

async function load(): Promise<void> {
    try {
        const loaded = await api.actionForm(props.uriKey, props.recordId, props.recordIds, props.action.key);

        // Relationship fields search through the action's own route, which repeats the checks of running it.
        const withOptionsPaths = loaded.fields.map((field) => ({
            ...field,
            meta: { ...field.meta, options_path: api.actionOptionsPath(props.uriKey, props.recordId, props.recordIds, props.action.key, field.attribute) },
        }));

        values.value = { ...loaded.values };
        form.value = { ...loaded, fields: withOptionsPaths };
        await focusFirst();
    } catch (error) {
        loadError.value = (error as ApiError).message;
    }
}

function submit(): void {
    if (form.value && !props.busy) {
        emit('submit', values.value);
    }
}

function cancel(): void {
    if (!props.busy) {
        emit('cancel');
    }
}

/** The fields are inert while the action runs, which drops the focus, so a failed run puts it on the first error. */
watch(
    () => props.busy,
    async (isBusy) => {
        if (isBusy) {
            return;
        }

        await nextTick();

        const key = Object.keys(props.errors).find((candidate) => document.getElementById(inputId(candidate.split('.')[0])) !== null);

        document.getElementById(key === undefined ? `${baseId}-message` : inputId(key.split('.')[0]))?.focus();
    },
);

onMounted(() => {
    dialog.value?.showModal();
    void load();
});
</script>

<template>
    <!-- Resets wrapping and alignment, because a list row's actions cell, which holds it, sets nowrap and right alignment. -->
    <dialog
        ref="dialog"
        class="fixed inset-0 m-0 h-full max-h-none w-full max-w-none overflow-y-auto bg-transparent p-4 text-left font-normal whitespace-normal text-ink"
        :aria-labelledby="`${baseId}-title`"
        :aria-describedby="description ? `${baseId}-description` : undefined"
        data-action-form
        @cancel.prevent="cancel"
    >
        <div class="flex min-h-full items-center justify-center">
            <form class="w-full max-w-lg rounded-lg border border-line bg-surface shadow-overlay" novalidate @submit.prevent="submit">
                <div class="border-b border-line-soft px-6 py-4">
                    <h2 :id="`${baseId}-title`" class="text-base font-semibold">{{ action.label }}</h2>
                    <p v-if="description" :id="`${baseId}-description`" class="mt-1 text-sm text-muted">{{ description }}</p>
                </div>

                <div class="flex flex-col gap-5 px-6 py-5" :inert="busy" :aria-busy="busy || (form === null && loadError === null)">
                    <p v-if="message" :id="`${baseId}-message`" role="alert" tabindex="-1" class="rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ message }}</p>
                    <p v-if="loadError" role="alert" class="text-sm text-danger">{{ loadError }}</p>
                    <p v-else-if="form === null" role="status" class="text-sm text-muted">{{ t('loading_named', { name: action.label.toLowerCase() }) }}</p>
                    <FormLayout v-else :nodes="nodes" :errors="errors" :heading-level="3">
                        <template #field="{ field }">
                            <div class="min-w-0">
                                <label :for="inputId(field.attribute)" class="text-sm font-medium">
                                    {{ field.label }}
                                    <template v-if="field.required?.create">
                                        <span class="text-danger" aria-hidden="true">*</span>
                                        <span class="sr-only">{{ t('required') }}</span>
                                    </template>
                                </label>
                                <div class="mt-1.5">
                                    <component
                                        :is="resolveField(field.component)"
                                        :field="field"
                                        mode="form"
                                        :model-value="values[field.attribute]"
                                        :display-value="form?.labels[field.attribute]"
                                        :form-values="values"
                                        :record-id="null"
                                        :input-id="inputId(field.attribute)"
                                        :described-by="fieldErrors(field) ? `${inputId(field.attribute)}-error` : field.help ? `${inputId(field.attribute)}-help` : undefined"
                                        :invalid="Boolean(fieldErrors(field))"
                                        :errors="nestedErrors(field)"
                                        @update:model-value="values[field.attribute] = $event"
                                    />
                                </div>
                                <p v-if="fieldErrors(field)" :id="`${inputId(field.attribute)}-error`" role="alert" class="mt-1 text-sm text-danger">{{ fieldErrors(field)?.[0] }}</p>
                                <p v-else-if="field.help" :id="`${inputId(field.attribute)}-help`" class="mt-1 text-sm text-muted">{{ field.help }}</p>
                            </div>
                        </template>
                    </FormLayout>
                </div>

                <div class="flex justify-end gap-2 rounded-b-lg bg-raised px-6 py-4">
                    <AppButton type="button" :disabled="busy" @click="cancel">{{ t('cancel') }}</AppButton>
                    <AppButton type="submit" :variant="action.destructive ? 'danger' : 'primary'" :disabled="busy || form === null" :aria-busy="busy">{{ action.label }}</AppButton>
                </div>
            </form>
        </div>
    </dialog>
</template>
