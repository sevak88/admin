<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Free-text tags with optional suggestions.
 *
 * Enter, a comma or leaving the input adds the typed text, so a tag is never lost by pressing Save.
 * It cannot be published with admin:publish, because it uses the internal AppPopoverLayer component.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>();

const MAX_SUGGESTIONS = 50;

const uniqueId = useId();
const listboxId = `${uniqueId}-suggestions`;
const box = useTemplateRef<HTMLElement>('box');
const input = useTemplateRef<HTMLInputElement>('input');
const listbox = useTemplateRef<HTMLElement>('listbox');

/** A working copy, because props only change when the form re-renders, so two changes in one tick would lose the first. */
const tags = ref<string[]>([]);

watch(
    () => props.modelValue,
    (value) => {
        tags.value = Array.isArray(value) ? value.map(String) : [];
    },
    { immediate: true },
);

const draft = ref('');
const announcement = ref('');
const isListOpen = ref(false);
const opensUpward = ref(false);
/** The highlighted suggestion, or -1 when Enter adds the typed text instead. */
const activeIndex = ref(-1);

const suggestions = computed(() => (props.field.meta.suggestions as string[] | undefined) ?? []);
const maxTags = computed(() => (props.field.meta.max_tags as number | null | undefined) ?? null);
const maxLength = computed(() => (props.field.meta.max_length as number | undefined) ?? 255);
const isFull = computed(() => maxTags.value !== null && tags.value.length >= maxTags.value);

const hasTag = (tag: string): boolean => tags.value.some((existing) => existing.toLowerCase() === tag.toLowerCase());

const matchingSuggestions = computed(() => {
    const term = draft.value.trim().toLowerCase();

    return suggestions.value.filter((suggestion) => !hasTag(suggestion) && suggestion.toLowerCase().includes(term)).slice(0, MAX_SUGGESTIONS);
});

const showsList = computed(() => isListOpen.value && !isFull.value && matchingSuggestions.value.length > 0);
const optionId = (index: number): string => `${uniqueId}-suggestion-${index}`;

function setTags(nextTags: string[]): void {
    tags.value = nextTags;
    emit('update:modelValue', nextTags);
}

function addTags(candidates: string[]): void {
    const added: string[] = [];
    const nextTags = [...tags.value];

    for (const candidate of candidates) {
        const tag = candidate.trim().slice(0, maxLength.value);

        if (tag === '' || (maxTags.value !== null && nextTags.length >= maxTags.value)) {
            continue;
        }

        if (nextTags.some((existing) => existing.toLowerCase() === tag.toLowerCase())) {
            announcement.value = t('tags_duplicate', { tag });

            continue;
        }

        nextTags.push(tag);
        added.push(tag);
    }

    draft.value = '';
    activeIndex.value = -1;

    if (added.length > 0) {
        announcement.value = t('tags_added', { tag: added.join(', ') });
        setTags(nextTags);
    }
}

async function removeTag(index: number): Promise<void> {
    announcement.value = t('tags_removed', { tag: tags.value[index] });
    setTags(tags.value.filter((_, tagIndex) => tagIndex !== index));

    await nextTick();

    input.value?.focus();
}

function openList(): void {
    const bounds = box.value?.getBoundingClientRect();

    opensUpward.value = bounds !== undefined && window.innerHeight - bounds.bottom < 260 && bounds.top > 260;
    isListOpen.value = true;
}

function closeList(): void {
    isListOpen.value = false;
    activeIndex.value = -1;
}

function onInput(event: Event): void {
    draft.value = (event.target as HTMLInputElement).value;
    activeIndex.value = -1;
    openList();
}

/** Pasted lists become one tag per comma or line. */
function onPaste(event: ClipboardEvent): void {
    const text = event.clipboardData?.getData('text') ?? '';

    if (/[,\n]/.test(text)) {
        event.preventDefault();
        addTags(`${draft.value}${text}`.split(/[,\n]/));
    }
}

function onBlur(): void {
    addTags([draft.value]);
    closeList();
}

async function moveActive(offset: 1 | -1): Promise<void> {
    if (!showsList.value) {
        openList();
    }

    activeIndex.value = Math.min(Math.max(activeIndex.value + offset, -1), matchingSuggestions.value.length - 1);

    await nextTick();

    listbox.value?.querySelector(`[id="${optionId(activeIndex.value)}"]`)?.scrollIntoView({ block: 'nearest' });
}

function onKeydown(event: KeyboardEvent): void {
    // Enter and commas finish a word in input methods for languages such as Japanese.
    if (event.isComposing) {
        return;
    }

    if (event.key === 'Enter' || event.key === ',') {
        const suggestion = event.key === 'Enter' && showsList.value ? matchingSuggestions.value[activeIndex.value] : undefined;

        // With nothing typed or highlighted, Enter saves the form, as in any other input.
        if (suggestion !== undefined || draft.value.trim() !== '' || event.key === ',') {
            event.preventDefault();
            addTags([suggestion ?? draft.value]);
        }
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        void moveActive(event.key === 'ArrowDown' ? 1 : -1);
    } else if (event.key === 'Escape' && showsList.value) {
        event.preventDefault();
        closeList();
    } else if (event.key === 'Backspace' && draft.value === '' && tags.value.length > 0) {
        event.preventDefault();
        void removeTag(tags.value.length - 1);
    }
}
</script>

<template>
    <div v-if="mode === 'form'" class="relative">
        <div
            ref="box"
            class="flex w-full flex-wrap items-center gap-1 rounded-md border px-1.5 py-1.5 text-sm has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-accent"
            :class="[invalid ? 'border-danger' : 'border-line', field.readonly ? 'bg-canvas text-muted' : 'cursor-text bg-surface']"
            data-tags-field
            @click="input?.focus()"
        >
            <ul v-if="tags.length > 0" class="contents" :aria-label="field.label">
                <li
                    v-for="(tag, index) in tags"
                    :key="tag"
                    class="inline-flex max-w-full items-center gap-0.5 rounded bg-accent-soft py-0.5 pl-2 text-xs font-medium text-accent"
                    :class="field.readonly ? 'pr-2' : 'pr-0.5'"
                >
                    <span class="truncate">{{ tag }}</span>
                    <button
                        v-if="!field.readonly"
                        type="button"
                        class="cursor-pointer rounded p-0.5 hover:bg-accent hover:text-accent-ink"
                        :aria-label="t('remove_option', { option: tag })"
                        :title="t('remove_option', { option: tag })"
                        data-tags-remove
                        @click.stop="removeTag(index)"
                    >
                        <X class="size-3" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <input
                :id="inputId"
                ref="input"
                type="text"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                :aria-expanded="showsList"
                :aria-controls="listboxId"
                :aria-activedescendant="showsList && activeIndex >= 0 ? optionId(activeIndex) : undefined"
                :value="draft"
                :maxlength="maxLength"
                :placeholder="isFull ? t('tags_max', { count: maxTags ?? 0 }) : t('tags_add')"
                :disabled="field.readonly"
                :readonly="isFull"
                :aria-invalid="invalid || undefined"
                :aria-describedby="describedBy"
                class="min-h-6 min-w-28 flex-1 bg-transparent px-1.5 text-ink outline-none placeholder:text-muted"
                @input="onInput"
                @focus="openList"
                @blur="onBlur"
                @paste="onPaste"
                @keydown="onKeydown"
            />
        </div>

        <AppPopoverLayer v-slot="{ floating }" :open="showsList">
            <ul
                v-show="showsList"
                :id="listboxId"
                ref="listbox"
                role="listbox"
                :aria-label="t('tags_suggestions')"
                class="max-h-60 w-full overflow-y-auto rounded-md bg-overlay p-1 shadow-overlay"
                :class="floating ? '' : ['absolute z-30', opensUpward ? 'bottom-full mb-1' : 'top-full mt-1']"
                data-tags-suggestions
                @pointerdown.prevent
                @mousedown.prevent
            >
                <li
                    v-for="(suggestion, index) in matchingSuggestions"
                    :id="optionId(index)"
                    :key="suggestion"
                    role="option"
                    :aria-selected="index === activeIndex"
                    class="cursor-pointer truncate rounded px-2 py-1.5 text-sm text-ink"
                    :class="{ 'bg-accent-soft': index === activeIndex }"
                    @pointerenter="activeIndex = index"
                    @click="addTags([suggestion])"
                >
                    {{ suggestion }}
                </li>
            </ul>
        </AppPopoverLayer>

        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
    </div>
    <span v-else-if="tags.length === 0" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="inline-flex flex-wrap gap-1">
        <span v-for="tag in tags" :key="tag" class="inline-flex max-w-full rounded bg-accent-soft px-2 py-0.5 text-xs font-medium text-accent">
            <span class="truncate">{{ tag }}</span>
        </span>
    </span>
</template>
