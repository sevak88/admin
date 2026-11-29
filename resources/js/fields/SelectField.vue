<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppCheckbox from '@/components/AppCheckbox.vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | number | null | (string | number)[]] }>();
const route = useRoute();

type OptionValue = string | number;

interface FieldOption {
    value: OptionValue;
    label: string;
    description?: string | null;
    color?: string | null;
}

/** Badge classes per palette colour, matching Select::BADGE_COLORS. */
const badgeClasses: Record<string, string> = {
    gray: 'bg-raised text-muted',
    blue: 'bg-accent-soft text-accent',
    green: 'bg-success-soft text-success',
    red: 'bg-danger-soft text-danger',
    amber: 'bg-warning-soft text-warning',
    purple: 'bg-violet-soft text-violet',
};

const options = computed(() => (props.field.meta.options ?? []) as FieldOption[]);
const isMultiple = computed(() => props.field.meta.multiple === true);
const display = computed(() => (props.field.meta.display as string | undefined) ?? 'dropdown');
const isInline = computed(() => props.field.meta.inline === true || display.value === 'buttons');
const isRequired = computed(() => props.field.required?.[(props.recordId !== undefined ? props.recordId !== null : Boolean(route.params.id)) ? 'update' : 'create'] ?? false);
const baseId = computed(() => props.inputId ?? `select-${props.field.attribute}`);

/** The chosen values, as a list in both modes, so the badges render the same way. */
const chosenValues = computed<OptionValue[]>(() => {
    if (isMultiple.value) {
        return Array.isArray(props.modelValue) ? (props.modelValue as OptionValue[]) : [];
    }

    return props.modelValue === null || props.modelValue === undefined || props.modelValue === '' ? [] : [props.modelValue as OptionValue];
});

const optionFor = (value: OptionValue): FieldOption | undefined => options.value.find((option) => String(option.value) === String(value));
/** Text the server sends for values no longer offered, such as a country left out later. */
const sentLabels = computed<Record<string, string>>(() => (typeof props.displayValue === 'object' ? (props.displayValue as Record<string, string>) : {}));
const labelFor = (value: OptionValue): string => optionFor(value)?.label ?? sentLabels.value[String(value)] ?? String(value);
const isChosen = (value: OptionValue): boolean => chosenValues.value.some((chosen) => String(chosen) === String(value));

/**
 * A working copy of the choices, because props only change when the form re-renders, so two clicks in one
 * tick would otherwise both start from the old list and the first would be lost.
 */
const workingChoices = ref<OptionValue[]>([]);

watch(chosenValues, (values) => (workingChoices.value = values), { immediate: true });

/**
 * Checkboxes keep the options' order, so a list reads the same way however the choices were clicked.
 */
function choose(value: OptionValue): void {
    if (!isMultiple.value) {
        emit('update:modelValue', value);

        return;
    }

    const wasChosen = workingChoices.value.some((chosen) => String(chosen) === String(value));
    const nextChoices = options.value
        .filter((option) =>
            String(option.value) === String(value) ? !wasChosen : workingChoices.value.some((chosen) => String(chosen) === String(option.value)),
        )
        .map((option) => option.value);

    workingChoices.value = nextChoices;
    emit('update:modelValue', nextChoices);
}

const choiceClasses = computed(() =>
    display.value === 'buttons'
        ? 'relative inline-flex cursor-pointer items-center rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control hover:bg-raised has-checked:border-accent has-checked:bg-accent has-checked:text-accent-ink has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent has-disabled:cursor-not-allowed has-disabled:opacity-60'
        : 'flex cursor-pointer items-start gap-2.5 text-sm has-disabled:cursor-not-allowed has-disabled:opacity-60',
);
</script>

<template>
    <AppSelect
        v-if="mode === 'form' && display === 'dropdown'"
        :model-value="isMultiple ? chosenValues : modelValue"
        :options="options"
        :multiple="isMultiple"
        :selected-label="chosenValues.length > 0 ? labelFor(chosenValues[0]) : undefined"
        :selected-labels="sentLabels"
        :input-id="inputId"
        :described-by="describedBy"
        :disabled="field.readonly"
        :invalid="invalid"
        @update:model-value="emit('update:modelValue', $event)"
    />
    <div
        v-else-if="mode === 'form'"
        :id="baseId"
        :role="isMultiple ? 'group' : 'radiogroup'"
        :aria-label="field.label"
        :aria-describedby="describedBy"
        :aria-invalid="invalid || undefined"
        :aria-required="isRequired || undefined"
        tabindex="-1"
        class="flex rounded-md focus-visible:outline-2 focus-visible:outline-accent"
        :class="display === 'buttons' ? 'flex-row flex-wrap gap-2' : isInline ? 'flex-row flex-wrap items-center gap-x-5 gap-y-2' : 'flex-col gap-2.5'"
        :data-select-display="display"
    >
        <label v-for="(option, index) in options" :key="String(option.value)" :class="choiceClasses">
            <AppCheckbox
                v-if="isMultiple && display !== 'buttons'"
                :id="`${baseId}-option-${index}`"
                :name="baseId"
                :value="String(option.value)"
                :model-value="isChosen(option.value)"
                :disabled="field.readonly"
                :aria-describedby="option.description ? `${baseId}-option-${index}-description` : undefined"
                class="mt-0.5"
                @update:model-value="choose(option.value)"
            />
            <input
                v-else
                :id="`${baseId}-option-${index}`"
                :type="isMultiple ? 'checkbox' : 'radio'"
                :name="baseId"
                :value="String(option.value)"
                :checked="isChosen(option.value)"
                :disabled="field.readonly"
                :aria-describedby="option.description && display !== 'buttons' ? `${baseId}-option-${index}-description` : undefined"
                :class="display === 'buttons' ? 'sr-only' : 'mt-0.5 size-4 flex-none accent-accent'"
                @change="choose(option.value)"
            />
            <span v-if="display === 'buttons'">{{ option.label }}</span>
            <span v-else class="flex flex-col">
                <span class="text-ink">{{ option.label }}</span>
                <span v-if="option.description" :id="`${baseId}-option-${index}-description`" class="text-muted">{{ option.description }}</span>
            </span>
        </label>
        <button
            v-if="!isMultiple && !isRequired && !field.readonly && chosenValues.length > 0"
            type="button"
            class="self-start rounded-md px-1.5 py-0.5 text-xs font-medium text-muted hover:bg-raised hover:text-ink"
            :class="{ 'self-center': isInline }"
            data-select-clear
            @click="emit('update:modelValue', null)"
        >
            {{ t('clear_selection') }}
        </button>
    </div>
    <span v-else-if="chosenValues.length === 0" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="inline-flex flex-wrap gap-1">
        <span
            v-for="value in chosenValues"
            :key="String(value)"
            class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 text-xs font-medium"
            :class="badgeClasses[optionFor(value)?.color ?? ''] ?? 'bg-accent-soft text-accent'"
        >
            <span v-if="optionFor(value)?.color" class="size-1.5 rounded-full bg-current" aria-hidden="true" />
            {{ labelFor(value) }}
        </span>
    </span>
</template>
