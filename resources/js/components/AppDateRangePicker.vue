<script setup lang="ts">
import { CalendarRange, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { addDays, addMonths, firstDayOfWeek, fromIsoDate, isIsoDate, monthGrid, todayIso, weekdayNames } from '@/lib/dates';
import { t } from '@/lib/i18n';

/**
 * One calendar for a first and a last day. The first choice starts a range, and the second ends it.
 * An earlier second choice swaps the two, so a range never runs backwards.
 */
const props = defineProps<{
    start: string | null;
    end: string | null;
    /** The range may stay without an end, which Done keeps. */
    openEnded?: boolean;
    min?: string | null;
    max?: string | null;
    inputId?: string;
    describedBy?: string;
    disabled?: boolean;
    invalid?: boolean;
}>();

const emit = defineEmits<{ change: [start: string | null, end: string | null] }>();

const locale = document.documentElement.lang || 'en';
const weekStart = firstDayOfWeek(locale);
const weekdays = weekdayNames(locale, weekStart);
const panelId = `${useId()}-range`;

const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();
const grid = ref<HTMLElement>();
const panel = ref<HTMLElement>();
const isOpen = ref(false);
const opensUpward = ref(false);
const focusedDate = ref(todayIso());
/** The first day while the second one is still to be chosen. */
const pendingStart = ref<string | null>(null);
const hoveredDate = ref<string | null>(null);
/** The range when the calendar opened, which Escape brings back. */
const openedWith = ref<[string | null, string | null]>([null, null]);

const startDate = computed(() => (isIsoDate(props.start) ? props.start : null));
const endDate = computed(() => (isIsoDate(props.end) ? props.end : null));

const days = computed(() => monthGrid(focusedDate.value, weekStart));
const monthLabel = computed(() => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(fromIsoDate(focusedDate.value)));
const fullDate = (iso: string): string => new Intl.DateTimeFormat(locale, { dateStyle: 'full' }).format(fromIsoDate(iso));
const shortDate = (iso: string): string => new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(fromIsoDate(iso));

const triggerLabel = computed(() => {
    if (!startDate.value) {
        return t('date_range_choose');
    }

    return endDate.value ? `${shortDate(startDate.value)} – ${shortDate(endDate.value)}` : t('date_range_from', { date: shortDate(startDate.value) });
});

/** The days drawn as the range: the chosen ones, or while choosing, up to the day under the pointer or the focus. */
const drawn = computed<[string, string] | null>(() => {
    if (pendingStart.value) {
        const other = hoveredDate.value ?? focusedDate.value;

        return other < pendingStart.value ? [other, pendingStart.value] : [pendingStart.value, other];
    }

    return startDate.value ? [startDate.value, endDate.value ?? startDate.value] : null;
});

const isEdge = (iso: string): boolean => drawn.value !== null && (iso === drawn.value[0] || iso === drawn.value[1]);
const isInside = (iso: string): boolean => drawn.value !== null && iso > drawn.value[0] && iso < drawn.value[1];
const isDisabled = (iso: string): boolean => Boolean((props.min && iso < props.min) || (props.max && iso > props.max));
const hint = computed(() => t(pendingStart.value ? 'date_range_pick_end' : 'date_range_pick_start'));

function focusDay(): void {
    void nextTick(() => grid.value?.querySelector<HTMLElement>('[tabindex="0"]')?.focus());
}

function open(): void {
    if (props.disabled || isOpen.value) {
        return;
    }

    const bounds = trigger.value?.getBoundingClientRect();

    opensUpward.value = bounds !== undefined && window.innerHeight - bounds.bottom < 420 && bounds.top > 420;
    focusedDate.value = startDate.value ?? (props.min && todayIso() < props.min ? props.min : props.max && todayIso() > props.max ? props.max : todayIso());
    pendingStart.value = null;
    hoveredDate.value = null;
    openedWith.value = [startDate.value, endDate.value];
    isOpen.value = true;
    focusDay();
}

function close(shouldRestoreFocus = true): void {
    if (!isOpen.value) {
        return;
    }

    isOpen.value = false;
    pendingStart.value = null;

    if (shouldRestoreFocus) {
        trigger.value?.focus();
    }
}

function choose(iso: string): void {
    if (isDisabled(iso)) {
        return;
    }

    focusedDate.value = iso;

    if (pendingStart.value === null) {
        pendingStart.value = iso;
        hoveredDate.value = null;

        // The start alone is a whole answer only when the end may stay open.
        if (props.openEnded) {
            emit('change', iso, null);
        }

        return;
    }

    const [first, last] = iso < pendingStart.value ? [iso, pendingStart.value] : [pendingStart.value, iso];

    emit('change', first, last);
    close();
}

function clearRange(): void {
    emit('change', null, null);
    close();
}

function moveFocus(iso: string): void {
    focusedDate.value = iso;
    hoveredDate.value = null;
    focusDay();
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

/** Listen on the document, because changing month removes the focused day from the panel. */
function closeOnEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isOpen.value) {
        event.preventDefault();

        if (pendingStart.value !== null && props.openEnded) {
            emit('change', ...openedWith.value);
        }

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
const holds = (node: Node): boolean => Boolean(root.value?.contains(node) || panel.value?.contains(node));

function closeOnOutsidePointer(event: PointerEvent): void {
    if (isOpen.value && !holds(event.target as Node)) {
        close(false);
    }
}

function closeWhenFocusLeaves(event: FocusEvent): void {
    if (isOpen.value && event.relatedTarget && !holds(event.relatedTarget as Node)) {
        close(false);
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', closeOnOutsidePointer);
    document.addEventListener('keydown', closeOnEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', closeOnOutsidePointer);
    document.removeEventListener('keydown', closeOnEscape);
});

const navClasses = 'rounded p-1 text-muted hover:bg-overlay-hover hover:text-ink';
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
            :class="startDate ? 'text-ink' : 'text-muted'"
            @click="isOpen ? close() : open()"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate">{{ triggerLabel }}</span>
            <CalendarRange class="size-4 flex-none text-muted" aria-hidden="true" />
        </button>

        <AppPopoverLayer v-slot="{ floating }" :open="isOpen">
            <div
                v-if="isOpen"
                :id="panelId"
                ref="panel"
                role="dialog"
                :aria-label="t('date_range_choose')"
                data-date-range-panel
                class="rounded-md bg-overlay p-3 text-sm text-ink shadow-overlay"
                :class="floating ? 'w-72 max-w-full' : ['absolute left-0 z-30 w-72 max-w-[calc(100vw-2rem)]', opensUpward ? 'bottom-full mb-1' : 'top-full mt-1']"
                @focusout="closeWhenFocusLeaves"
            >
                <div class="flex items-center justify-between gap-1">
                    <button type="button" :class="navClasses" :aria-label="t('previous_year')" :title="t('previous_year')" @click="focusedDate = addMonths(focusedDate, -12)"><ChevronsLeft class="size-4" aria-hidden="true" /></button>
                    <button type="button" :class="navClasses" :aria-label="t('previous_month')" :title="t('previous_month')" @click="focusedDate = addMonths(focusedDate, -1)"><ChevronLeft class="size-4" aria-hidden="true" /></button>
                    <p class="grow text-center font-medium first-letter:uppercase" aria-live="polite">{{ monthLabel }}</p>
                    <button type="button" :class="navClasses" :aria-label="t('next_month')" :title="t('next_month')" @click="focusedDate = addMonths(focusedDate, 1)"><ChevronRight class="size-4" aria-hidden="true" /></button>
                    <button type="button" :class="navClasses" :aria-label="t('next_year')" :title="t('next_year')" @click="focusedDate = addMonths(focusedDate, 12)"><ChevronsRight class="size-4" aria-hidden="true" /></button>
                </div>

                <table ref="grid" role="grid" class="mt-2 w-full table-fixed border-collapse text-center" @keydown="onGridKeydown" @pointerleave="hoveredDate = null">
                    <thead>
                        <tr>
                            <th v-for="weekday in weekdays" :key="weekday.long" scope="col" :abbr="weekday.long" class="pb-1 text-xs font-medium text-muted">{{ weekday.short }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="week in 6" :key="week">
                            <td v-for="day in days.slice((week - 1) * 7, week * 7)" :key="day.iso" class="py-0.5" :class="{ 'bg-accent-soft': isInside(day.iso) }">
                                <button
                                    type="button"
                                    :data-date="day.iso"
                                    :tabindex="day.iso === focusedDate ? 0 : -1"
                                    :aria-label="fullDate(day.iso)"
                                    :aria-pressed="isEdge(day.iso)"
                                    :aria-current="day.iso === todayIso() ? 'date' : undefined"
                                    :aria-disabled="isDisabled(day.iso) || undefined"
                                    class="inline-flex size-8 items-center justify-center rounded-md tabular-nums"
                                    :class="[
                                        isEdge(day.iso) ? 'bg-accent font-medium text-accent-ink' : isDisabled(day.iso) ? 'cursor-not-allowed opacity-30' : 'hover:bg-overlay-hover',
                                        !isEdge(day.iso) && !day.isCurrentMonth && !isDisabled(day.iso) ? 'text-muted opacity-60' : '',
                                        day.iso === todayIso() && !isEdge(day.iso) ? 'font-semibold text-accent ring-1 ring-accent' : '',
                                    ]"
                                    @pointerenter="hoveredDate = day.iso"
                                    @click="choose(day.iso)"
                                >
                                    {{ day.day }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-2">
                    <p class="min-w-0 truncate text-xs text-muted" aria-live="polite">{{ hint }}</p>
                    <div class="flex flex-none gap-1">
                        <button type="button" class="rounded px-2 py-1 text-muted hover:bg-overlay-hover hover:text-ink" data-range-clear @click="clearRange">{{ t('clear') }}</button>
                        <button v-if="openEnded && pendingStart" type="button" class="rounded bg-accent px-2 py-1 text-accent-ink hover:opacity-90" data-range-done @click="close()">{{ t('done') }}</button>
                    </div>
                </div>
            </div>
        </AppPopoverLayer>
    </div>
</template>
