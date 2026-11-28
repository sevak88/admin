<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Hours, minutes and optional seconds as selects, always 24-hour, so the value matches what is stored.
 * The minute step and the min and max limits narrow the choices, and the server checks them again.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

interface TimeParts {
    hours: string;
    minutes: string;
    seconds: string;
}

const withSeconds = computed(() => props.field.meta.with_seconds === true);
const minuteStep = computed(() => Number(props.field.meta.minute_step ?? 1));
const min = computed(() => (props.field.meta.min as string | null | undefined) ?? '00:00');
const max = computed(() => (props.field.meta.max as string | null | undefined) ?? '23:59');

const pad = (value: number): string => String(value).padStart(2, '0');
const range = (from: number, to: number, step = 1): string[] =>
    Array.from({ length: Math.floor((to - from) / step) + 1 }, (_, index) => pad(from + index * step));

function parse(value: unknown): TimeParts | null {
    const match = /^(\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(value ?? ''));

    return match ? { hours: match[1], minutes: match[2], seconds: match[3] ?? '00' } : null;
}

/** Held locally, so choosing hours and minutes in quick succession cannot lose either. */
const parts = ref<TimeParts | null>(parse(props.modelValue));

watch(
    () => props.modelValue,
    (value) => {
        parts.value = parse(value);
    },
);

const [minHour, minMinute] = [computed(() => Number(min.value.slice(0, 2))), computed(() => Number(min.value.slice(3, 5)))];
const [maxHour, maxMinute] = [computed(() => Number(max.value.slice(0, 2))), computed(() => Number(max.value.slice(3, 5)))];

const hourOptions = computed(() => range(minHour.value, maxHour.value).map((hour) => ({ value: hour, label: hour })));

/** Minutes on the step, and inside the limits when the chosen hour is the first or last one allowed. */
function minutesFor(hours: string | undefined): string[] {
    const hour = Number(hours);

    return range(0, 59, minuteStep.value).filter(
        (minute) => !(hour === minHour.value && Number(minute) < minMinute.value) && !(hour === maxHour.value && Number(minute) > maxMinute.value),
    );
}

const minuteOptions = computed(() => minutesFor(parts.value?.hours).map((minute) => ({ value: minute, label: minute })));
const secondOptions = range(0, 59).map((second) => ({ value: second, label: second }));

function emitParts(next: TimeParts | null): void {
    parts.value = next;
    emit('update:modelValue', next === null ? null : `${next.hours}:${next.minutes}${withSeconds.value ? `:${next.seconds}` : ''}`);
}

/**
 * Choosing an hour keeps the minutes when they are still allowed, or moves to the first allowed minute.
 */
function setHours(hours: unknown): void {
    if (hours === null || hours === undefined || hours === '') {
        emitParts(null);

        return;
    }

    const allowed = minutesFor(String(hours));
    const minutes = parts.value && allowed.includes(parts.value.minutes) ? parts.value.minutes : (allowed[0] ?? '00');

    emitParts({ hours: String(hours), minutes, seconds: parts.value?.seconds ?? '00' });
}

function setPart(part: 'minutes' | 'seconds', value: unknown): void {
    if (parts.value && value !== null && value !== undefined) {
        emitParts({ ...parts.value, [part]: String(value) });
    }
}

const formattedValue = computed(() => {
    const value = parse(props.modelValue);

    if (!value) {
        return null;
    }

    return new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
        hour: 'numeric',
        minute: '2-digit',
        ...(withSeconds.value ? { second: '2-digit' } : {}),
    }).format(new Date(2000, 0, 1, Number(value.hours), Number(value.minutes), Number(value.seconds)));
});
</script>

<template>
    <div v-if="mode === 'form'" class="flex items-center gap-2" data-time-input>
        <div class="w-24">
            <AppSelect
                :model-value="parts?.hours ?? null"
                :options="hourOptions"
                :input-id="inputId"
                :described-by="describedBy"
                :aria-label="`${field.label}, ${t('hours')}`"
                :placeholder="t('hours')"
                :disabled="field.readonly"
                :invalid="invalid"
                @update:model-value="setHours"
            />
        </div>
        <span class="text-muted" aria-hidden="true">:</span>
        <div class="w-24">
            <AppSelect
                :model-value="parts?.minutes ?? null"
                :options="minuteOptions"
                :input-id="inputId ? `${inputId}-minutes` : undefined"
                :described-by="describedBy"
                :aria-label="`${field.label}, ${t('minutes')}`"
                :placeholder="t('minutes')"
                :disabled="field.readonly || !parts"
                :invalid="invalid"
                :clearable="false"
                @update:model-value="setPart('minutes', $event)"
            />
        </div>
        <template v-if="withSeconds">
            <span class="text-muted" aria-hidden="true">:</span>
            <div class="w-24">
                <AppSelect
                    :model-value="parts?.seconds ?? null"
                    :options="secondOptions"
                    :input-id="inputId ? `${inputId}-seconds` : undefined"
                    :described-by="describedBy"
                    :aria-label="`${field.label}, ${t('seconds')}`"
                    :placeholder="t('seconds')"
                    :disabled="field.readonly || !parts"
                    :invalid="invalid"
                    :clearable="false"
                    @update:model-value="setPart('seconds', $event)"
                />
            </div>
        </template>
    </div>
    <span v-else class="tabular-nums" :class="{ 'text-muted': !formattedValue }">{{ formattedValue ?? t('empty') }}</span>
</template>
