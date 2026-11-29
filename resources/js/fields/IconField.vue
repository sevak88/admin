<script setup lang="ts">
import { ChevronsUpDown, Search } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, useTemplateRef, watch } from 'vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { drawIcon, iconLabel, iconSet, loadIconSet } from '@/lib/iconSet';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A searchable grid of Lucide icons. They come from dist/admin-icons.js, which loads with the first icon field on a page.
 *
 * It cannot be published with admin:publish, because it depends on that file and internal components.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const COLUMNS = 7;
/** Drawing every icon at once is slow, so the grid grows as it scrolls. */
const PAGE = 140;

const uniqueId = useId();
const listboxId = `${uniqueId}-icons`;
const root = useTemplateRef<HTMLElement>('root');
const trigger = useTemplateRef<HTMLButtonElement>('trigger');
const searchInput = useTemplateRef<HTMLInputElement>('searchInput');
const listbox = useTemplateRef<HTMLElement>('listbox');
const panel = useTemplateRef<HTMLElement>('panel');

const isOpen = ref(false);
const opensUpward = ref(false);
const searchTerm = ref('');
const activeIndex = ref(0);
const shownCount = ref(PAGE);
const hasFailed = ref(false);
/** The icon chosen when the panel opened. */
const openedWith = ref<string | null>(null);

const value = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null));
const valueNodes = computed(() => (value.value === null ? undefined : iconSet.value?.[value.value]));
const names = computed(() => (props.field.meta.names as string[] | null | undefined) ?? Object.keys(iconSet.value ?? {}));

const matches = computed(() => {
    const words = searchTerm.value.toLowerCase().split(/[\s-]+/).filter(Boolean);

    const found = names.value.filter((name) => words.every((word) => name.includes(word)));
    const chosen = openedWith.value;

    // Words that start with the search come first, so `shop` finds a shopping bag before a bishop.
    if (words.length > 0) {
        const startsWell = (name: string): boolean => words.every((word) => name.split('-').some((part) => part.startsWith(word)));

        return [...found.filter(startsWell), ...found.filter((name) => !startsWell(name))];
    }

    // The chosen icon comes first, so the grid never draws a thousand others to reach it.
    return chosen !== null && found.includes(chosen) ? [chosen, ...found.filter((name) => name !== chosen)] : found;
});
const shown = computed(() => matches.value.slice(0, shownCount.value));
const optionId = (index: number): string => `${uniqueId}-icon-${index}`;

async function load(): Promise<void> {
    try {
        await loadIconSet();
        hasFailed.value = false;
    } catch {
        hasFailed.value = true;
    }
}

async function open(): Promise<void> {
    if (props.field.readonly || isOpen.value) {
        return;
    }

    const bounds = trigger.value?.getBoundingClientRect();

    opensUpward.value = bounds !== undefined && window.innerHeight - bounds.bottom < 340 && bounds.top > 340;
    searchTerm.value = '';
    isOpen.value = true;
    void load();

    openedWith.value = value.value;
    activeIndex.value = 0;
    shownCount.value = PAGE;

    await nextTick();

    searchInput.value?.focus();
    scrollActiveIntoView();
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

function choose(name: string | null): void {
    emit('update:modelValue', name);
    close();
}

function scrollActiveIntoView(): void {
    listbox.value?.querySelector(`[id="${optionId(activeIndex.value)}"]`)?.scrollIntoView({ block: 'nearest' });
}

async function moveActive(position: number): Promise<void> {
    activeIndex.value = Math.min(Math.max(position, 0), matches.value.length - 1);
    shownCount.value = Math.max(shownCount.value, activeIndex.value + PAGE);

    await nextTick();

    scrollActiveIntoView();
}

/** The search keeps its focus. Left and Right move in the grid only at the ends of the typed text. */
function onKeydown(event: KeyboardEvent): void {
    const input = searchInput.value;
    const isAtStart = input?.selectionStart === 0 && input.selectionEnd === 0;
    const isAtEnd = input?.selectionStart === input?.value.length;

    if (event.key === 'Escape') {
        event.preventDefault();
        close();
    } else if (event.key === 'Tab') {
        close(false);
    } else if (event.key === 'Enter') {
        event.preventDefault();

        if (matches.value[activeIndex.value]) {
            choose(matches.value[activeIndex.value]);
        }
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        void moveActive(activeIndex.value + (event.key === 'ArrowDown' ? COLUMNS : -COLUMNS));
    } else if ((event.key === 'ArrowRight' && isAtEnd) || (event.key === 'ArrowLeft' && (isAtStart || searchTerm.value === ''))) {
        event.preventDefault();
        void moveActive(activeIndex.value + (event.key === 'ArrowRight' ? 1 : -1));
    }
}

function onTriggerKeydown(event: KeyboardEvent): void {
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        void open();
    }
}

function onScroll(): void {
    const list = listbox.value;

    if (list && shownCount.value < matches.value.length && list.scrollHeight - list.scrollTop - list.clientHeight < 200) {
        shownCount.value += PAGE;
    }
}

watch(searchTerm, () => {
    activeIndex.value = 0;
    shownCount.value = PAGE;
    listbox.value?.scrollTo({ top: 0 });
});

/** Below `sm` the panel is teleported out of the root, so both are checked. */
function closeOnOutsidePointer(event: PointerEvent): void {
    const target = event.target as Node;

    if (isOpen.value && !root.value?.contains(target) && !panel.value?.contains(target)) {
        close(false);
    }
}

/** A chosen icon is drawn wherever it shows, and an empty one needs no file. */
watch(
    value,
    (name) => {
        if (name !== null && iconSet.value === null) {
            void load();
        }
    },
    { immediate: true },
);

onMounted(() => document.addEventListener('pointerdown', closeOnOutsidePointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', closeOnOutsidePointer));
</script>

<template>
    <div v-if="mode === 'form'" ref="root" class="relative max-w-xs">
        <button
            :id="inputId"
            ref="trigger"
            type="button"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            :aria-describedby="describedBy"
            :aria-invalid="invalid || undefined"
            :disabled="field.readonly"
            class="flex w-full cursor-pointer items-center gap-2.5 rounded-md border border-line bg-surface px-3 py-2 text-left text-sm disabled:cursor-default disabled:bg-canvas disabled:text-muted aria-invalid:border-danger"
            :class="value ? 'text-ink' : 'text-muted'"
            @click="isOpen ? close() : open()"
            @keydown="onTriggerKeydown"
        >
            <component :is="() => drawIcon(valueNodes ?? [], 'size-5 flex-none')" v-if="valueNodes" />
            <span class="min-w-0 flex-1 truncate">{{ value ? iconLabel(value) : t('icon_choose') }}</span>
            <ChevronsUpDown class="size-4 flex-none text-muted" aria-hidden="true" />
        </button>

        <AppPopoverLayer v-slot="{ floating }" :open="isOpen">
            <div
                v-if="isOpen"
                ref="panel"
                role="dialog"
                :aria-label="t('icon_choose')"
                class="rounded-md bg-overlay shadow-overlay"
                :class="floating ? 'w-full' : ['absolute left-0 z-30 w-80 max-w-[calc(100vw-2rem)]', opensUpward ? 'bottom-full mb-1' : 'top-full mt-1']"
                data-icon-panel
                @keydown="onKeydown"
            >
                <div class="relative border-b border-line">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                    <input
                        ref="searchInput"
                        v-model="searchTerm"
                        type="search"
                        role="combobox"
                        aria-expanded="true"
                        autocomplete="off"
                        :placeholder="t('icon_search')"
                        :aria-label="t('icon_search')"
                        :aria-controls="listboxId"
                        :aria-activedescendant="matches.length > 0 ? optionId(activeIndex) : undefined"
                        class="w-full rounded-t-md bg-transparent py-2 pr-3 pl-9 text-sm text-ink outline-none placeholder:text-muted"
                    />
                </div>

                <p v-if="hasFailed" role="alert" class="px-3 py-4 text-sm text-danger">{{ t('icon_unavailable') }}</p>
                <p v-else-if="iconSet === null" role="status" class="px-3 py-4 text-sm text-muted">{{ t('loading_more') }}</p>
                <p v-else-if="matches.length === 0" class="px-3 py-4 text-sm text-muted">{{ t('no_options') }}</p>
                <ul
                    v-else
                    :id="listboxId"
                    ref="listbox"
                    role="listbox"
                    :aria-label="t('icon_choose')"
                    class="grid max-h-60 grid-cols-7 gap-1 overflow-y-auto p-2"
                    @scroll.passive="onScroll"
                >
                    <li
                        v-for="(name, index) in shown"
                        :id="optionId(index)"
                        :key="name"
                        role="option"
                        :aria-selected="name === value"
                        :aria-label="iconLabel(name)"
                        :title="iconLabel(name)"
                        class="flex aspect-square cursor-pointer items-center justify-center rounded-md"
                        :class="[name === value ? 'bg-accent text-accent-ink' : index === activeIndex ? 'bg-overlay-hover text-ink' : 'text-ink', index === activeIndex ? 'ring-1 ring-accent ring-inset' : '']"
                        @pointerenter="activeIndex = index"
                        @click="choose(name)"
                    >
                        <component :is="() => drawIcon(iconSet?.[name] ?? [], 'size-5')" />
                    </li>
                </ul>

                <div class="flex items-center justify-between gap-2 border-t border-line px-3 py-2 text-xs text-muted">
                    <span class="truncate" aria-live="polite">{{ matches[activeIndex] ? iconLabel(matches[activeIndex]) : '' }}</span>
                    <button v-if="value" type="button" class="flex-none cursor-pointer rounded px-2 py-1 hover:bg-overlay-hover hover:text-ink" data-icon-clear @click="choose(null)">{{ t('clear') }}</button>
                </div>
            </div>
        </AppPopoverLayer>
    </div>
    <span v-else-if="value === null" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="inline-flex items-center gap-2" :title="iconLabel(value)">
        <component :is="() => drawIcon(valueNodes ?? [], 'size-5 flex-none')" v-if="valueNodes" />
        <span v-if="mode === 'detail' || !valueNodes">{{ iconLabel(value) }}</span>
        <span v-else class="sr-only">{{ iconLabel(value) }}</span>
    </span>
</template>
