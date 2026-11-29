<script setup lang="ts">
import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A monospace textarea with line numbers. Tab types spaces, and Escape then Tab leaves the editor, so the keyboard is never trapped.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const EXCERPT_LENGTH = 80;

const code = computed(() => (props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue)));
const rows = computed(() => Number(props.field.meta.rows ?? 10));
const indent = computed(() => ' '.repeat(Number(props.field.meta.tab_size ?? 4)));
const lineCount = computed(() => code.value.split('\n').length);
const excerpt = computed(() => {
    const line = code.value.replace(/\s+/g, ' ').trim();

    return line.length > EXCERPT_LENGTH ? `${line.slice(0, EXCERPT_LENGTH)}…` : line;
});

const lines = ref<HTMLElement>();
const letsTabLeave = ref(false);

/** Typing through the browser keeps its undo history. The fallback is for browsers without it. */
function typeText(input: HTMLTextAreaElement, text: string): void {
    if (!document.execCommand('insertText', false, text)) {
        input.setRangeText(text, input.selectionStart, input.selectionEnd, 'end');
        emit('update:modelValue', input.value);
    }
}

function removeBefore(input: HTMLTextAreaElement, count: number): void {
    input.setSelectionRange(input.selectionStart - count, input.selectionStart);

    if (!document.execCommand('delete')) {
        input.setRangeText('', input.selectionStart, input.selectionEnd, 'end');
        emit('update:modelValue', input.value);
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        letsTabLeave.value = true;

        return;
    }

    const input = event.target as HTMLTextAreaElement;

    if (event.key === 'Tab' && !letsTabLeave.value && !event.ctrlKey && !event.altKey && !event.metaKey && !props.field.readonly) {
        event.preventDefault();

        if (event.shiftKey) {
            const lineStart = input.value.lastIndexOf('\n', input.selectionStart - 1) + 1;
            const spaces = /^ */.exec(input.value.slice(lineStart, input.selectionStart))?.[0].length ?? 0;
            const count = Math.min(spaces, indent.value.length);

            if (count > 0 && input.value.slice(input.selectionStart - count, input.selectionStart).trim() === '') {
                removeBefore(input, count);
            }
        } else {
            typeText(input, indent.value);
        }
    } else if (event.key === 'Enter' && !event.isComposing && !event.ctrlKey && !event.metaKey) {
        const lineStart = input.value.lastIndexOf('\n', input.selectionStart - 1) + 1;
        const spaces = /^[ \t]*/.exec(input.value.slice(lineStart, input.selectionStart))?.[0] ?? '';

        // A new line keeps the indentation of the one before it.
        if (spaces !== '') {
            event.preventDefault();
            typeText(input, `\n${spaces}`);
        }
    }

    letsTabLeave.value = false;
}

function onScroll(event: Event): void {
    if (lines.value) {
        lines.value.scrollTop = (event.target as HTMLElement).scrollTop;
    }
}

const textClasses = 'font-mono text-[0.8125rem] leading-5';
</script>

<template>
    <div
        v-if="mode === 'form'"
        class="flex overflow-hidden rounded-md border bg-surface has-[textarea:focus-visible]:outline-2 has-[textarea:focus-visible]:outline-offset-2 has-[textarea:focus-visible]:outline-accent"
        :class="invalid ? 'border-danger' : 'border-line'"
        data-code-editor
    >
        <div ref="lines" class="relative w-11 flex-none overflow-hidden border-r border-line bg-raised text-right text-muted select-none" :class="textClasses" aria-hidden="true">
            <div class="absolute inset-x-0 top-0 px-2 py-2">
                <div v-for="line in lineCount" :key="line">{{ line }}</div>
            </div>
        </div>
        <textarea
            :id="inputId"
            :value="code"
            :rows="rows"
            :disabled="field.readonly"
            wrap="off"
            spellcheck="false"
            autocomplete="off"
            autocapitalize="off"
            :aria-invalid="invalid || undefined"
            :aria-describedby="[describedBy, `${inputId}-keys`].filter(Boolean).join(' ')"
            class="min-w-0 flex-1 resize-y bg-transparent px-3 py-2 text-ink outline-none disabled:bg-canvas disabled:text-muted"
            :class="textClasses"
            :style="{ tabSize: indent.length }"
            @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
            @keydown="onKeydown"
            @scroll.passive="onScroll"
        />
        <span :id="`${inputId}-keys`" class="sr-only">{{ t('code_keys') }}</span>
    </div>
    <span v-else-if="code === ''" class="text-muted">{{ t('empty') }}</span>
    <code v-else-if="mode === 'index'" class="font-mono text-xs">{{ excerpt }}</code>
    <pre v-else class="max-h-96 overflow-auto rounded-md bg-raised px-3 py-2" :class="textClasses" tabindex="0" :aria-label="field.label">{{ code }}</pre>
</template>
