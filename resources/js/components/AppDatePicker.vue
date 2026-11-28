<script setup lang="ts">
import { Calendar, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { addDays, addMonths, firstDayOfWeek, fromIsoDate, isIsoDate, monthGrid, todayIso, weekdayNames } from '@/lib/dates';
import { t } from '@/lib/i18n';

const props = defineProps<{
    /** A date as Y-m-d, or with withTime as Y-m-dTH:i. */
    modelValue: unknown;
    withTime?: boolean;
    inputId?: string;
    describedBy?: string;
    disabled?: boolean;
    invalid?: boolean;
    /** Text shown while no date is chosen, instead of the default prompt. */
    placeholder?: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const locale = document.documentElement.lang || 'en';
const weekStart = firstDayOfWeek(locale);
const weekdays = weekdayNames(locale, weekStart);

const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();
const grid = ref<HTMLElement>();
const panel = ref<HTMLElement>();

const panelId = `${useId()}-calendar`;
const isOpen = ref(false);
const opensUpward = ref(false);
const focusedDate = ref(todayIso());

const selectedDate = computed(() => {
    const date = String(props.modelValue ?? '').slice(0, 10);

    return isIsoDate(date) ? date : null;
});

function parseTime(value: unknown): { hours: string; minutes: string } {
    const match = /T(\d{2}):(\d{2})/.exec(String(value ?? ''));

    return { hours: match?.[1] ?? '00', minutes: match?.[2] ?? '00' };
}

/**
 * Held locally, so changing hours and minutes in quick succession cannot lose either.
 */
const timeParts = ref(parseTime(props.modelValue));

const days = computed(() => monthGrid(focusedDate.value, weekStart));
const monthLabel = computed(() => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(fromIsoDate(focusedDate.value)));
const fullDate = (iso: string): string => new Intl.DateTimeFormat(locale, { dateStyle: 'full' }).format(fromIsoDate(iso));

const triggerLabel = computed(() => {
    if (!selectedDate.value) {
        return props.placeholder ?? t('choose_date');
    }

    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(fromIsoDate(selectedDate.value));

    return props.withTime ? `${date}, ${timeParts.value.hours}:${timeParts.value.minutes}` : date;
});

function emitValue(date: string | null): void {
    if (date === null) {
        emit('update:modelValue', null);
    } else {
        emit('update:modelValue', props.withTime ? `${date}T${timeParts.value.hours}:${timeParts.value.minutes}` : date);
    }
}

function focusDay(): void {
    nextTick(() => grid.value?.querySelector<HTMLElement>('[tabindex="0"]')?.focus());
}

function open(): void {
    if (props.disabled || isOpen.value) {
        return;
    }

    const bounds = trigger.value?.getBoundingClientRect();

    opensUpward.value = bounds !== undefined && window.innerHeight - bounds.bottom < 400 && bounds.top > 400;
    focusedDate.value = selectedDate.value ?? todayIso();
    isOpen.value = true;
    focusDay();
}

function close(shouldRestoreFocus = true): void {
    if (!isOpen.value) {
        return;
    }

    isOpen.value = false;

    if (shouldRestoreFocus) {
        trigger.value?.focus();
    }
}

function selectDate(iso: string): void {
    focusedDate.value = iso;
    emitValue(iso);

    if (!props.withTime) {
        close();
    }
}

function selectToday(): void {
    selectDate(todayIso());
}

function clearValue(): void {
    emitValue(null);
    close();
}

function moveFocus(iso: string): void {
    focusedDate.value = iso;
    focusDay();
}

function onTimeChange(part: 'hours' | 'minutes', event: Event): void {
    const input = event.target as HTMLInputElement;
    const limit = part === 'hours' ? 23 : 59;
    const value = String(Math.min(Math.max(Number.parseInt(input.value, 10) || 0, 0), limit)).padStart(2, '0');

    input.value = value;
    timeParts.value = { ...timeParts.value, [part]: value };

    emitValue(selectedDate.value ?? focusedDate.value);
}

function onGridKeydown(event: KeyboardEvent): void {
    const weekOffset = days.value.findIndex((day) => day.iso === focusedDate.value) % 7;
    const actions: Record<string, () => void> = {
        ArrowLeft: () => moveFocus(addDays(focusedDate.value, -1)),
        ArrowRight: () => moveFocus(addDays(focusedDate.value, 1)),
        ArrowUp: () => moveFocus(addDays(focusedDate.value, -7)),
        ArrowDown: () => moveFocus(addDays(focusedDate.value, 7)),
        Home: () => moveFocus(addDays(focusedDate.value, -weekOffset)),
        End: () => moveFocus(addDays(focusedDate.value, 6 - weekOffset)),
        PageUp: () => moveFocus(addMonths(focusedDate.value, event.shiftKey ? -12 : -1)),
        PageDown: () => moveFocus(addMonths(focusedDate.value, event.shiftKey ? 12 : 1)),
    };

    const action = actions[event.key];

    if (action) {
        event.preventDefault();
        action();
    }
}

/**
 * Listen on the document, because changing month removes the focused day from the panel.
 */
function closeOnEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isOpen.value) {
        event.preventDefault();
        close();
    }
}

function onTriggerKeydown(event: KeyboardEvent): void {
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        open();
    }
}

/** Below `sm` the panel is teleported out of the root, so both are checked. */
function isInside(node: Node): boolean {
    return Boolean(root.value?.contains(node) || panel.value?.contains(node));
}

function closeOnOutsidePointer(event: PointerEvent): void {
    if (isOpen.value && !isInside(event.target as Node)) {
        close(false);
    }
}

function closeWhenFocusLeaves(event: FocusEvent): void {
    if (isOpen.value && event.relatedTarget && !isInside(event.relatedTarget as Node)) {
        close(false);
    }
}

watch(
    () => props.modelValue,
    (value) => {
        timeParts.value = parseTime(value);
    },
);

watch(selectedDate, (date) => {
    if (date && !isOpen.value) {
        focusedDate.value = date;
    }
});

onMounted(() => {
    document.addEventListener('pointerdown', closeOnOutsidePointer);
    document.addEventListener('keydown', closeOnEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', closeOnOutsidePointer);
    document.removeEventListener('keydown', closeOnEscape);
});
</script>

<template>
    <div ref="root" class="relative" @focusout="closeWhenFocusLeaves">
        <button
            :id="inputId"
            ref="trigger"
            type="button"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            :aria-controls="panelId"
            :aria-describedby="describedBy"
            :aria-invalid="invalid || undefined"
            :disabled="disabled"
            class="flex w-full items-center justify-between gap-2 rounded-md border border-line bg-surface px-3 py-2 text-left text-sm disabled:bg-canvas disabled:text-muted aria-invalid:border-danger"
            :class="selectedDate ? 'text-ink' : 'text-muted'"
            @click="isOpen ? close() : open()"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate">{{ triggerLabel }}</span>
            <Calendar class="size-4 flex-none text-muted" aria-hidden="true" />
        </button>

        <AppPopoverLayer v-slot="{ floating }" :open="isOpen">
            <div
                v-if="isOpen"
                :id="panelId"
                ref="panel"
                role="dialog"
                :aria-label="t('choose_date')"
                data-date-panel
                class="rounded-md bg-overlay p-3 text-sm text-ink shadow-overlay"
                :class="floating ? 'w-72 max-w-full' : ['absolute left-0 z-30 w-72 max-w-[calc(100vw-2rem)]', opensUpward ? 'bottom-full mb-1' : 'top-full mt-1']"
                @focusout="closeWhenFocusLeaves"
            >
                <div class="flex items-center justify-between gap-1">
                    <button type="button" class="rounded p-1 text-muted hover:bg-overlay-hover hover:text-ink" :aria-label="t('previous_year')" :title="t('previous_year')" @click="focusedDate = addMonths(focusedDate, -12)">
                        <ChevronsLeft class="size-4" aria-hidden="true" />
                    </button>
                    <button type="button" class="rounded p-1 text-muted hover:bg-overlay-hover hover:text-ink" :aria-label="t('previous_month')" :title="t('previous_month')" @click="focusedDate = addMonths(focusedDate, -1)">
                        <ChevronLeft class="size-4" aria-hidden="true" />
                    </button>
                    <p class="grow text-center font-medium first-letter:uppercase" aria-live="polite" data-month-label>{{ monthLabel }}</p>
                    <button type="button" class="rounded p-1 text-muted hover:bg-overlay-hover hover:text-ink" :aria-label="t('next_month')" :title="t('next_month')" @click="focusedDate = addMonths(focusedDate, 1)">
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </button>
                    <button type="button" class="rounded p-1 text-muted hover:bg-overlay-hover hover:text-ink" :aria-label="t('next_year')" :title="t('next_year')" @click="focusedDate = addMonths(focusedDate, 12)">
                        <ChevronsRight class="size-4" aria-hidden="true" />
                    </button>
                </div>

                <table ref="grid" role="grid" class="mt-2 w-full table-fixed text-center" @keydown="onGridKeydown">
                    <thead>
                        <tr>
                            <th v-for="weekday in weekdays" :key="weekday.long" scope="col" :abbr="weekday.long" class="pb-1 text-xs font-medium text-muted">{{ weekday.short }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="week in 6" :key="week">
                            <td v-for="day in days.slice((week - 1) * 7, week * 7)" :key="day.iso" class="p-0.5">
                                <button
                                    type="button"
                                    :data-date="day.iso"
                                    :tabindex="day.iso === focusedDate ? 0 : -1"
                                    :aria-label="fullDate(day.iso)"
                                    :aria-pressed="day.iso === selectedDate"
                                    :aria-current="day.iso === todayIso() ? 'date' : undefined"
                                    class="inline-flex size-8 items-center justify-center rounded-md tabular-nums"
                                    :class="[
                                        day.iso === selectedDate ? 'bg-accent font-medium text-accent-ink' : 'hover:bg-overlay-hover',
                                        day.iso !== selectedDate && !day.isCurrentMonth ? 'text-muted opacity-60' : '',
                                        day.iso === todayIso() && day.iso !== selectedDate ? 'font-semibold text-accent ring-1 ring-accent' : '',
                                    ]"
                                    @click="selectDate(day.iso)"
                                >
                                    {{ day.day }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="withTime" class="mt-3 flex items-center gap-2 border-t border-line pt-3">
                    <span class="text-muted">{{ t('time') }}</span>
                    <input
                        type="number"
                        min="0"
                        max="23"
                        inputmode="numeric"
                        :aria-label="t('hours')"
                        :value="timeParts.hours"
                        class="ml-auto w-16 rounded-md border border-line bg-surface px-2 py-1 text-center text-ink tabular-nums"
                        @change="onTimeChange('hours', $event)"
                    />
                    <span aria-hidden="true">:</span>
                    <input
                        type="number"
                        min="0"
                        max="59"
                        inputmode="numeric"
                        :aria-label="t('minutes')"
                        :value="timeParts.minutes"
                        class="w-16 rounded-md border border-line bg-surface px-2 py-1 text-center text-ink tabular-nums"
                        @change="onTimeChange('minutes', $event)"
                    />
                </div>

                <div class="mt-3 flex items-center justify-between border-t border-line pt-2">
                    <button type="button" class="rounded px-2 py-1 text-accent hover:bg-accent-soft" @click="selectToday">{{ t('today') }}</button>
                    <div class="flex gap-1">
                        <button type="button" class="rounded px-2 py-1 text-muted hover:bg-overlay-hover hover:text-ink" @click="clearValue">{{ t('clear') }}</button>
                        <button v-if="withTime" type="button" class="rounded bg-accent px-2 py-1 text-accent-ink hover:opacity-90" @click="close()">{{ t('done') }}</button>
                    </div>
                </div>
            </div>
        </AppPopoverLayer>
    </div>
</template>
