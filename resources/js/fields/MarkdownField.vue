<script setup lang="ts">
import { Bold, Code, Heading, Image, Italic, Link, List, ListOrdered, Quote } from 'lucide-vue-next';
import { type Component, computed, nextTick, onBeforeUnmount, ref, useTemplateRef } from 'vue';
import { inputClasses } from '@/fields/styles';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A Markdown textarea with a toolbar and a preview made on the server, as the saved text will be shown.
 *
 * Lists and detail pages show the HTML the server sends as the label, which it has sanitized.
 * It cannot be published with admin:publish, because it calls an API route and uses the icon library.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

interface ToolbarButton {
    icon: Component;
    label: string;
    run: (input: HTMLTextAreaElement) => void;
    key?: string;
}

const EXCERPT_LENGTH = 120;
const LIST_MARK = /^(?:[-*]|\d+\.) /;

const markdown = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));
const rows = computed(() => Number(props.field.meta.rows ?? 10));
const input = useTemplateRef<HTMLTextAreaElement>('input');
const isPreviewing = ref(false);
const previewHtml = ref<string | null>(null);
const previewError = ref<string | null>(null);
const isLoading = ref(false);
let latestRequest = 0;

/** The formatted text of a saved value. A value without one, such as a repeater's, shows as typed. */
const html = computed(() => (typeof props.displayValue === 'string' ? props.displayValue : null));

/** Plain text for the list. DOMParser never runs scripts or loads images from the markup. */
const excerpt = computed(() => {
    const text = (html.value === null ? markdown.value : (new DOMParser().parseFromString(html.value, 'text/html').body.textContent ?? '')).replace(/\s+/g, ' ').trim();

    return text.length > EXCERPT_LENGTH ? `${text.slice(0, EXCERPT_LENGTH)}…` : text;
});

/** Replace the selection through the browser, which keeps its undo history, then select a part of the new text. */
function replaceSelection(element: HTMLTextAreaElement, text: string, selectFrom: number, selectTo: number): void {
    const start = element.selectionStart;

    element.focus();

    if (!document.execCommand('insertText', false, text)) {
        element.setRangeText(text, element.selectionStart, element.selectionEnd, 'end');
        emit('update:modelValue', element.value);
    }

    element.setSelectionRange(start + selectFrom, start + selectTo);
}

/** Put marks around the selection, or take them off when it has them. */
function wrap(element: HTMLTextAreaElement, mark: string, placeholder: string): void {
    const { selectionStart: start, selectionEnd: end, value } = element;
    const selected = value.slice(start, end);

    // The marks may be just outside the selection, as they are right after they were added.
    if (value.slice(start - mark.length, start) === mark && value.slice(end, end + mark.length) === mark) {
        element.setSelectionRange(start - mark.length, end + mark.length);
        replaceSelection(element, selected, 0, selected.length);

        return;
    }

    if (selected.length >= mark.length * 2 && selected.startsWith(mark) && selected.endsWith(mark)) {
        const inner = selected.slice(mark.length, -mark.length);

        replaceSelection(element, inner, 0, inner.length);

        return;
    }

    const inner = selected || placeholder;

    replaceSelection(element, `${mark}${inner}${mark}`, mark.length, mark.length + inner.length);
}

/** Put a mark before every selected line in place of a similar one, or take it off when they all have it. */
function prefixLines(element: HTMLTextAreaElement, prefix: (index: number) => string, pattern: RegExp, replaces: RegExp = pattern): void {
    const start = element.value.lastIndexOf('\n', element.selectionStart - 1) + 1;
    const nextBreak = element.value.indexOf('\n', element.selectionEnd);
    const end = nextBreak === -1 ? element.value.length : nextBreak;
    const lines = element.value.slice(start, end).split('\n');
    const areMarked = lines.every((line) => pattern.test(line));
    const text = lines.map((line, index) => (areMarked ? line.replace(pattern, '') : `${prefix(index)}${line.replace(replaces, '')}`)).join('\n');

    element.setSelectionRange(start, end);
    replaceSelection(element, text, lines.length > 1 ? 0 : text.length, text.length);
}

function insertLink(element: HTMLTextAreaElement, mark: string): void {
    const selected = element.value.slice(element.selectionStart, element.selectionEnd) || t('markdown_text');
    const text = `${mark}[${selected}](https://)`;
    const from = mark.length + selected.length + 3;

    replaceSelection(element, text, from, from + 8);
}

function insertCode(element: HTMLTextAreaElement): void {
    const selected = element.value.slice(element.selectionStart, element.selectionEnd);

    if (selected.includes('\n')) {
        replaceSelection(element, `\`\`\`\n${selected}\n\`\`\``, 4, 4 + selected.length);
    } else {
        wrap(element, '`', t('markdown_text'));
    }
}

const buttons: Record<string, ToolbarButton> = {
    bold: { icon: Bold, label: t('rich_text_bold'), key: 'b', run: (element) => wrap(element, '**', t('markdown_text')) },
    italic: { icon: Italic, label: t('rich_text_italic'), key: 'i', run: (element) => wrap(element, '_', t('markdown_text')) },
    heading: { icon: Heading, label: t('rich_text_heading_2'), run: (element) => prefixLines(element, () => '## ', /^#{1,6} /) },
    link: { icon: Link, label: t('rich_text_link'), key: 'k', run: (element) => insertLink(element, '') },
    image: { icon: Image, label: t('rich_text_image'), run: (element) => insertLink(element, '!') },
    list: { icon: List, label: t('rich_text_bullet_list'), run: (element) => prefixLines(element, () => '- ', /^[-*] /, LIST_MARK) },
    'ordered-list': { icon: ListOrdered, label: t('rich_text_ordered_list'), run: (element) => prefixLines(element, (index) => `${index + 1}. `, /^\d+\. /, LIST_MARK) },
    quote: { icon: Quote, label: t('rich_text_blockquote'), run: (element) => prefixLines(element, () => '> ', /^> /) },
    code: { icon: Code, label: t('rich_text_code'), run: insertCode },
};

const toolbar = computed(() => ((props.field.meta.toolbar as string[] | undefined) ?? []).filter((name) => name in buttons));

function onKeydown(event: KeyboardEvent): void {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) {
        return;
    }

    const name = toolbar.value.find((candidate) => buttons[candidate].key === event.key.toLowerCase());

    if (name && input.value) {
        event.preventDefault();
        event.stopPropagation();
        buttons[name].run(input.value);
    }
}

async function preview(): Promise<void> {
    const requestNumber = ++latestRequest;

    isPreviewing.value = true;
    isLoading.value = true;
    previewError.value = null;

    try {
        const rendered = await api.previewMarkdown(markdown.value, props.field.meta.images === true);

        if (requestNumber === latestRequest) {
            previewHtml.value = rendered;
        }
    } catch (error) {
        if (requestNumber === latestRequest) {
            previewError.value = (error as ApiError).message;
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

async function write(): Promise<void> {
    latestRequest++;
    isPreviewing.value = false;

    await nextTick();

    input.value?.focus();
}

onBeforeUnmount(() => latestRequest++);

const tabClasses = (isActive: boolean): string =>
    `cursor-pointer rounded px-2 py-1 text-xs font-medium ${isActive ? 'bg-surface text-ink shadow-control' : 'text-muted hover:text-ink'}`;
</script>

<template>
    <div v-if="mode === 'form'" class="rounded-md border" :class="invalid ? 'border-danger' : 'border-line'" data-markdown-editor>
        <div class="flex flex-wrap items-center gap-1 rounded-t-md border-b border-line bg-raised px-2 py-1.5">
            <div v-if="toolbar.length > 0" role="toolbar" :aria-label="t('rich_text_toolbar', { field: field.label })" class="flex flex-wrap gap-0.5">
                <button
                    v-for="name in toolbar"
                    :key="name"
                    type="button"
                    class="inline-flex cursor-pointer rounded p-1.5 text-muted hover:bg-line hover:text-ink disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="field.readonly || isPreviewing"
                    :aria-label="buttons[name].label"
                    :title="buttons[name].label"
                    :data-markdown-button="name"
                    @mousedown.prevent
                    @click="input && buttons[name].run(input)"
                >
                    <component :is="buttons[name].icon" class="size-4" aria-hidden="true" />
                </button>
            </div>
            <div class="ml-auto flex gap-0.5 rounded-md bg-line-soft p-0.5">
                <button type="button" :class="tabClasses(!isPreviewing)" :aria-pressed="!isPreviewing" @click="write">{{ t('markdown_write') }}</button>
                <button type="button" :class="tabClasses(isPreviewing)" :aria-pressed="isPreviewing" data-markdown-preview @click="preview">{{ t('markdown_preview') }}</button>
            </div>
        </div>
        <textarea
            v-show="!isPreviewing"
            :id="inputId"
            ref="input"
            :value="markdown"
            :rows="rows"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :class="[inputClasses, 'block rounded-t-none border-0 font-mono text-[0.8125rem] leading-6']"
            @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value || null)"
            @keydown="onKeydown"
        />
        <div v-if="isPreviewing" class="min-h-32 px-4 py-3 text-sm" aria-live="polite" :aria-busy="isLoading" data-markdown-html>
            <p v-if="previewError" role="alert" class="text-danger">{{ previewError }}</p>
            <p v-else-if="isLoading && previewHtml === null" class="text-muted">{{ t('loading_more') }}</p>
            <p v-else-if="previewHtml === null" class="text-muted">{{ t('markdown_nothing') }}</p>
            <!-- The server sanitized it. -->
            <div v-else class="admin-rich-text" v-html="previewHtml" />
        </div>
    </div>
    <span v-else-if="markdown === ''" class="text-muted">{{ t('empty') }}</span>
    <span v-else-if="mode === 'index'">{{ excerpt }}</span>
    <div v-else-if="html !== null" class="admin-rich-text" v-html="html" />
    <span v-else class="whitespace-pre-wrap">{{ markdown }}</span>
</template>
