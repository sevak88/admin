<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Amounts stay decimal strings, such as "1299.50", from the API to the input and back, so no float rounding
 * creeps in. Numbers are only made for Intl formatting on lists and the detail page.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const locale = document.documentElement.lang || undefined;
const currency = computed(() => (props.field.meta.currency as string | null | undefined) ?? null);
const decimals = computed(() => Number(props.field.meta.decimals ?? 2));

const formatter = computed(
    () =>
        new Intl.NumberFormat(locale, {
            ...(currency.value ? { style: 'currency', currency: currency.value } : {}),
            minimumFractionDigits: decimals.value,
            maximumFractionDigits: decimals.value,
        }),
);

/** The currency symbol, and whether this language writes it before or after the amount. */
const symbol = computed(() => {
    if (!currency.value) {
        return null;
    }

    const parts = formatter.value.formatToParts(1);
    const currencyIndex = parts.findIndex((part) => part.type === 'currency');

    return currencyIndex === -1
        ? null
        : { text: parts[currencyIndex].value, isBefore: currencyIndex < parts.findIndex((part) => part.type === 'integer') };
});

const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');
const formattedValue = computed(() => (isEmpty.value ? null : formatter.value.format(Number(props.modelValue))));

/** What is typed, kept apart from the value so the input never jumps while typing. */
const draft = ref('');

watch(
    () => props.modelValue,
    (value) => {
        const text = value === null || value === undefined ? '' : String(value);

        if (text !== draft.value) {
            draft.value = text;
        }
    },
    { immediate: true },
);

/**
 * Accept a comma as the decimal mark, and drop anything that cannot be part of an amount.
 */
function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const cleaned = input.value.replace(',', '.').replace(/[^\d.-]/g, '');

    if (cleaned !== input.value) {
        input.value = cleaned;
    }

    draft.value = cleaned;
    emit('update:modelValue', cleaned === '' ? null : cleaned);
}

/**
 * Pad to the field's places on blur, with string maths. Extra places are left for the server to refuse.
 */
function onBlur(): void {
    const match = /^(-?)(\d*)(?:\.(\d*))?$/.exec(draft.value);

    if (!match || draft.value === '' || draft.value === '-' || (match[3]?.length ?? 0) > decimals.value) {
        return;
    }

    const whole = match[2].replace(/^0+(?=\d)/, '') || '0';
    const fraction = (match[3] ?? '').padEnd(decimals.value, '0');
    const padded = `${match[1]}${whole}${decimals.value > 0 ? `.${fraction}` : ''}`;

    draft.value = padded;
    emit('update:modelValue', padded);
}
</script>

<template>
    <div v-if="mode === 'form'" class="relative">
        <span
            v-if="symbol"
            class="pointer-events-none absolute inset-y-0 flex items-center text-sm text-muted"
            :class="symbol.isBefore ? 'left-3' : 'right-3'"
            aria-hidden="true"
            data-price-symbol
        >
            {{ symbol.text }}
        </span>
        <input
            :id="inputId"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            :value="draft"
            :placeholder="(0).toFixed(decimals)"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="[describedBy, currency ? `${inputId}-currency` : null].filter(Boolean).join(' ') || undefined"
            :class="[inputClasses, 'tabular-nums', { 'text-right': symbol && !symbol.isBefore }]"
            :style="symbol ? { [symbol.isBefore ? 'paddingLeft' : 'paddingRight']: `calc(${symbol.text.length}ch + 1.25rem)` } : undefined"
            @input="onInput"
            @blur="onBlur"
        />
        <span v-if="currency" :id="`${inputId}-currency`" class="sr-only">{{ currency }}</span>
    </div>
    <span v-else class="tabular-nums" :class="{ 'text-muted': !formattedValue }">{{ formattedValue ?? t('empty') }}</span>
</template>
