<script setup lang="ts">
import { Check, ChevronsUpDown, LoaderCircle, Search, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { t } from '@/lib/i18n';

export interface SelectOption {
    value: string | number;
    label: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: unknown;
        options: SelectOption[];
        /** Text for a selected value that is not in the options, such as a relation outside the search results. */
        selectedLabel?: string;
        /** The same for multiple mode, keyed by value. */
        selectedLabels?: Record<string, string>;
        placeholder?: string;
        inputId?: string;
        describedBy?: string;
        ariaLabel?: string;
        disabled?: boolean;
        invalid?: boolean;
        /** Search on the server: the component emits `search` instead of filtering. */
        remote?: boolean;
        loading?: boolean;
        /** More remote options exist: the component emits `load-more` near the end of the list. */
        hasMore?: boolean;
        clearable?: boolean;
        /** Choose several options. The value is then a list, and the panel stays open while choosing. */
        multiple?: boolean;
        /** The panel's edge that lines up with the control. `end` lets it grow to the left, for controls at the right of the screen. */
        align?: 'start' | 'end';
        /** Drops the border in single mode, for controls that stand off the page by their surface and shadow alone. An invalid value still shows the danger border. */
        borderless?: boolean;
    }>(),
    { clearable: true, align: 'start' },
);

const emit = defineEmits<{
    'update:modelValue': [value: string | number | null | (string | number)[]];
    search: [term: string];
    'load-more': [];
}>();

const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();
const searchInput = ref<HTMLInputElement>();
const listbox = ref<HTMLElement>();
const loader = ref<HTMLElement>();
const panel = ref<HTMLElement>();

const uniqueId = useId();
const listboxId = `${uniqueId}-listbox`;
const isOpen = ref(false);
const opensUpward = ref(false);
const searchTerm = ref('');
const activeIndex = ref(0);

let isLoadingMore = false;

const selectedValues = computed<(string | number)[]>(() => (Array.isArray(props.modelValue) ? (props.modelValue as (string | number)[]) : []));

const hasValue = computed(() =>
    props.multiple ? selectedValues.value.length > 0 : props.modelValue !== null && props.modelValue !== undefined && props.modelValue !== '',
);

const isSelected = (value: string | number): boolean =>
    props.multiple
        ? selectedValues.value.some((selectedValue) => String(selectedValue) === String(value))
        : hasValue.value && String(value) === String(props.modelValue);

const labelFor = (value: string | number): string =>
    props.options.find((option) => String(option.value) === String(value))?.label ?? props.selectedLabels?.[String(value)] ?? String(value);

const triggerLabel = computed(() => {
    const selected = props.options.find((option) => isSelected(option.value));

    return selected?.label ?? (hasValue.value ? (props.selectedLabel ?? String(props.modelValue)) : (props.placeholder ?? t('select_placeholder')));
});

const showsSearch = computed(() => props.remote || props.options.length > 7);

const visibleOptions = computed<(SelectOption | { value: null; label: string })[]>(() => {
    const term = searchTerm.value.trim().toLowerCase();
    const matches = props.remote || term === '' ? props.options : props.options.filter((option) => option.label.toLowerCase().includes(term));

    if (props.multiple) {
        // Last, so it appearing after the first choice never moves the highlighted option.
        return props.clearable && term === '' && hasValue.value ? [...matches, { value: null, label: t('clear_selection') }] : matches;
    }

    return props.clearable && term === '' ? [{ value: null, label: props.placeholder ?? t('select_placeholder') }, ...matches] : matches;
});

const optionId = (index: number): string => `${uniqueId}-option-${index}`;
const activeOptionId = computed(() => (isOpen.value && visibleOptions.value[activeIndex.value] ? optionId(activeIndex.value) : undefined));

async function open(): Promise<void> {
    if (props.disabled || isOpen.value) {
        return;
    }

    const bounds = (props.multiple ? root.value : trigger.value)?.getBoundingClientRect();

    opensUpward.value = bounds !== undefined && window.innerHeight - bounds.bottom < 300 && bounds.top > 300;
    searchTerm.value = '';
    isOpen.value = true;
    activeIndex.value = Math.max(visibleOptions.value.findIndex((option) => option.value !== null && isSelected(option.value)), 0);

    await nextTick();

    (showsSearch.value ? searchInput.value : listbox.value)?.focus();
    scrollActiveIntoView();
}

function close(shouldRestoreFocus = true): void {
    if (!isOpen.value) {
        return;
    }

    isOpen.value = false;

    if (props.remote && searchTerm.value !== '') {
        emit('search', '');
    }

    if (shouldRestoreFocus) {
        trigger.value?.focus();
    }
}

function choose(option: { value: string | number | null }): void {
    if (!props.multiple) {
        emit('update:modelValue', option.value);
        close();

        return;
    }

    const optionValue = option.value;

    if (optionValue === null) {
        emit('update:modelValue', []);
        moveActive(0);

        return;
    }

    emit(
        'update:modelValue',
        isSelected(optionValue)
            ? selectedValues.value.filter((selectedValue) => String(selectedValue) !== String(optionValue))
            : [...selectedValues.value, optionValue],
    );
}

/**
 * In multiple mode a chosen option keeps the accent background, so the keyboard highlight uses grey and an outline instead.
 */
function optionClasses(option: { value: string | number | null }, index: number): string[] {
    const isActive = index === activeIndex.value;

    if (!props.multiple) {
        return [isActive ? 'bg-accent-soft' : '', option.value === null ? 'text-muted' : 'text-ink'];
    }

    if (option.value !== null && isSelected(option.value)) {
        return ['bg-accent-soft font-medium text-accent', isActive ? 'ring-1 ring-inset ring-accent' : ''];
    }

    return [isActive ? 'bg-overlay-hover' : '', option.value === null ? 'text-muted' : 'text-ink'];
}

function scrollActiveIntoView(): void {
    listbox.value?.querySelector(`[id="${optionId(activeIndex.value)}"]`)?.scrollIntoView({ block: 'nearest' });
}

function moveActive(position: number): void {
    const lastIndex = visibleOptions.value.length - 1;

    if (lastIndex < 0) {
        return;
    }

    activeIndex.value = Math.min(Math.max(position, 0), lastIndex);
    nextTick(scrollActiveIntoView);
}

function onPanelKeydown(event: KeyboardEvent): void {
    const actions: Record<string, () => void> = {
        ArrowDown: () => moveActive(activeIndex.value + 1),
        ArrowUp: () => moveActive(activeIndex.value - 1),
        Home: () => moveActive(0),
        End: () => moveActive(visibleOptions.value.length - 1),
        Escape: () => close(),
        Enter: () => {
            const option = visibleOptions.value[activeIndex.value];

            if (option) {
                choose(option);
            }
        },
    };

    if (event.key === 'Tab') {
        close(false);

        return;
    }

    const action = actions[event.key];

    if (action) {
        event.preventDefault();
        action();
    }
}

/**
 * Remove one choice with its badge button, then return focus to the combobox, because the badge is gone.
 */
function removeValue(value: string | number): void {
    emit(
        'update:modelValue',
        selectedValues.value.filter((selectedValue) => String(selectedValue) !== String(value)),
    );
    trigger.value?.focus();
}

/** A click anywhere in the multiple box opens the list, as it would on a native field. */
function onFieldClick(): void {
    if (!props.disabled) {
        isOpen.value ? close() : open();
    }
}

function onTriggerKeydown(event: KeyboardEvent): void {
    if (props.multiple && event.key === 'Backspace' && !isOpen.value && selectedValues.value.length > 0) {
        event.preventDefault();
        removeValue(selectedValues.value[selectedValues.value.length - 1]);

        return;
    }

    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        open();
    }
}

function onSearchInput(): void {
    activeIndex.value = 0;

    // New results start at the top, otherwise a shorter list looks like it was scrolled to the end.
    if (listbox.value) {
        listbox.value.scrollTop = 0;
    }

    if (props.remote) {
        emit('search', searchTerm.value);
    }
}

function onListScroll(): void {
    const list = listbox.value;

    if (list && props.hasMore && !props.loading && list.scrollHeight - list.scrollTop - list.clientHeight < 40) {
        isLoadingMore = true;
        emit('load-more');
    }
}

/** Below `sm` the panel is teleported out of the root, so both are checked. */
function closeOnOutsidePointer(event: PointerEvent): void {
    const target = event.target as Node;

    if (isOpen.value && !root.value?.contains(target) && !panel.value?.contains(target)) {
        close(false);
    }
}

/**
 * Loading the next page starts just before the end of the list, so bring the loader into view.
 *
 * A search also loads, but it must stay at the top of the list.
 */
watch(
    () => props.loading,
    async (isLoading) => {
        if (isLoading && isLoadingMore) {
            await nextTick();

            loader.value?.scrollIntoView({ block: 'nearest' });
        }

        if (!isLoading) {
            isLoadingMore = false;
        }
    },
);

watch(
    () => props.options,
    () => {
        activeIndex.value = Math.min(activeIndex.value, Math.max(visibleOptions.value.length - 1, 0));
    },
);

onMounted(() => document.addEventListener('pointerdown', closeOnOutsidePointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', closeOnOutsidePointer));
</script>

<template>
    <div ref="root" class="relative">
        <!--
            In multiple mode each badge has its own remove button, and a button cannot
            contain buttons, so the box is a div and the combobox is the button beside the badges.
        -->
        <div
            v-if="multiple"
            data-select-field
            class="flex w-full items-center gap-2 rounded-md border bg-surface py-1.5 pr-3 pl-1.5 text-sm has-[[role=combobox]:focus-visible]:outline-2 has-[[role=combobox]:focus-visible]:outline-offset-2 has-[[role=combobox]:focus-visible]:outline-accent"
            :class="[invalid ? 'border-danger' : 'border-line', disabled ? 'bg-canvas text-muted' : 'cursor-pointer']"
            @click="onFieldClick"
        >
            <ul v-if="hasValue" class="flex min-w-0 flex-1 flex-wrap gap-1" :aria-label="t('selected_options')" data-select-badges>
                <li
                    v-for="value in selectedValues"
                    :key="String(value)"
                    class="inline-flex max-w-full items-center gap-0.5 rounded bg-accent-soft py-0.5 pl-2 text-xs font-medium text-accent"
                    :class="disabled ? 'pr-2' : 'pr-0.5'"
                >
                    <span class="truncate">{{ labelFor(value) }}</span>
                    <button
                        v-if="!disabled"
                        type="button"
                        data-select-remove
                        class="cursor-pointer rounded p-0.5 hover:bg-accent hover:text-accent-ink"
                        :aria-label="t('remove_option', { option: labelFor(value) })"
                        :title="t('remove_option', { option: labelFor(value) })"
                        @click.stop="removeValue(value)"
                    >
                        <X class="size-3" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <button
                :id="inputId"
                ref="trigger"
                type="button"
                role="combobox"
                aria-haspopup="listbox"
                :aria-expanded="isOpen"
                :aria-controls="listboxId"
                :aria-label="ariaLabel"
                :aria-describedby="describedBy"
                :aria-invalid="invalid || undefined"
                :disabled="disabled"
                class="flex min-h-6 cursor-pointer items-center justify-between gap-2 text-left outline-none disabled:cursor-default"
                :class="hasValue ? 'flex-none' : 'flex-1 pl-1.5 text-muted'"
                @click.stop="isOpen ? close() : open()"
                @keydown="onTriggerKeydown"
            >
                <span v-if="!hasValue" class="truncate">{{ placeholder ?? t('select_placeholder') }}</span>
                <ChevronsUpDown class="size-4 flex-none text-muted" aria-hidden="true" />
            </button>
        </div>
        <button
            v-else
            :id="inputId"
            ref="trigger"
            type="button"
            role="combobox"
            aria-haspopup="listbox"
            :aria-expanded="isOpen"
            :aria-controls="listboxId"
            :aria-label="ariaLabel"
            :aria-describedby="describedBy"
            :aria-invalid="invalid || undefined"
            :disabled="disabled"
            class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md border bg-surface px-3 py-2 text-left text-sm disabled:cursor-default disabled:bg-canvas disabled:text-muted aria-invalid:border-danger"
            :class="[hasValue ? 'text-ink' : 'text-muted', borderless ? 'border-transparent shadow-control' : 'border-line']"
            @click="isOpen ? close() : open()"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate"><slot name="trigger">{{ triggerLabel }}</slot></span>
            <ChevronsUpDown class="size-4 flex-none text-muted" aria-hidden="true" data-select-chevron />
        </button>

        <AppPopoverLayer v-slot="{ floating }" :open="isOpen">
            <div
                v-show="isOpen"
                ref="panel"
                data-select-panel
                class="rounded-md bg-overlay shadow-overlay"
                :class="
                    floating
                        ? 'w-full min-w-44'
                        : ['absolute z-30 w-full min-w-44', opensUpward ? 'bottom-full mb-1' : 'top-full mt-1', align === 'end' ? 'right-0' : 'left-0']
                "
                @keydown="onPanelKeydown"
            >
                <div v-if="showsSearch" class="relative border-b border-line">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                    <input
                        ref="searchInput"
                        v-model="searchTerm"
                        type="search"
                        role="searchbox"
                        autocomplete="off"
                        :placeholder="t('search_options')"
                        :aria-label="t('search_options')"
                        :aria-controls="listboxId"
                        :aria-activedescendant="activeOptionId"
                        class="w-full rounded-t-md bg-transparent py-2 pr-3 pl-9 text-sm text-ink outline-none placeholder:text-muted"
                        @input="onSearchInput"
                    />
                </div>

                <ul
                    :id="listboxId"
                    ref="listbox"
                    role="listbox"
                    tabindex="-1"
                    :aria-label="ariaLabel"
                    :aria-multiselectable="multiple || undefined"
                    :aria-activedescendant="showsSearch ? undefined : activeOptionId"
                    :aria-busy="loading || undefined"
                    class="max-h-60 overflow-y-auto p-1 outline-none"
                    @scroll.passive="onListScroll"
                >
                    <li
                        v-for="(option, index) in visibleOptions"
                        :id="optionId(index)"
                        :key="option.value ?? 'none'"
                        role="option"
                        :aria-selected="option.value === null ? !multiple && !hasValue : isSelected(option.value)"
                        class="flex cursor-pointer items-center justify-between gap-2 rounded px-2 py-1.5 text-sm"
                        :class="optionClasses(option, index)"
                        @pointerenter="activeIndex = index"
                        @click="choose(option)"
                    >
                        <span class="truncate">{{ option.label }}</span>
                        <Check v-if="option.value !== null && isSelected(option.value)" class="size-4 flex-none text-accent" aria-hidden="true" />
                    </li>
                    <li v-if="loading" ref="loader" role="presentation" data-select-loader class="flex items-center justify-center gap-2 px-2 py-2 text-sm text-muted">
                        <LoaderCircle class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                        {{ t('loading_more') }}
                    </li>
                </ul>

                <p v-if="!loading && visibleOptions.length === 0" class="px-3 pt-1 pb-3 text-sm text-muted">{{ t('no_options') }}</p>
            </div>
        </AppPopoverLayer>
    </div>
</template>
