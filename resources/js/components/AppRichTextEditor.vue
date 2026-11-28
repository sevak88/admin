<script setup lang="ts">
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { Component } from 'vue';
import {
    Bold,
    Code,
    CodeXml,
    Heading2,
    Heading3,
    Heading4,
    ImagePlus,
    Italic,
    Link,
    List,
    ListOrdered,
    Minus,
    Redo2,
    SquareCode,
    Strikethrough,
    TextQuote,
    Underline,
    Undo2,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { t } from '@/lib/i18n';
import { richTextExtensions } from '@/lib/richText';

/**
 * TipTap editor for the rich text field.
 *
 * It is loaded on demand by RichTextField, so it builds into its own chunk
 * and pages without a rich text field never download it.
 */
const props = defineProps<{
    modelValue: string | null;
    inputId?: string;
    label: string;
    describedBy?: string;
    invalid?: boolean;
    disabled?: boolean;
    /** Keep images and offer an image button, from RichText::allowImages(). */
    allowImages?: boolean;
    /** From RichText::fullHtml(). TipTap only keeps the markup its extensions know, so it does not use this. */
    fullHtml?: boolean;
    /** Extra attributes to keep, by element, from RichText::allowAttributes(). */
    attributes?: Record<string, string[]>;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

/** Which address bar is open: a link for the selection, or an image to insert. */
const urlEditor = ref<'link' | 'image' | null>(null);
const urlValue = ref('');
const urlInput = ref<HTMLInputElement>();

/** Whether the HTML source is shown in a text box instead of the editor, and the text in it. */
const sourceMode = ref(false);
const sourceHtml = ref('');
const sourceInput = ref<HTMLTextAreaElement>();

const editor = useEditor({
    content: props.modelValue ?? '',
    editable: !props.disabled,
    extensions: richTextExtensions({ allowImages: props.allowImages, attributes: props.attributes }),
    editorProps: {
        attributes: {
            role: 'textbox',
            'aria-multiline': 'true',
            ...(props.inputId ? { id: props.inputId } : {}),
            'aria-label': props.label,
            ...(props.describedBy ? { 'aria-describedby': props.describedBy } : {}),
        },
    },
    onUpdate: ({ editor: changedEditor }) => {
        emit('update:modelValue', changedEditor.isEmpty ? null : changedEditor.getHTML());
    },
});

/** Replace the content when the value changes from outside, such as after loading a record. */
watch(
    () => props.modelValue,
    (value) => {
        if (sourceMode.value) {
            if ((value ?? '') !== sourceHtml.value) {
                sourceHtml.value = value ?? '';
            }

            return;
        }

        if (editor.value && (value ?? '') !== (editor.value.isEmpty ? '' : editor.value.getHTML())) {
            editor.value.commands.setContent(value ?? '', { emitUpdate: false });
        }
    },
);

watch(
    () => props.disabled,
    (isDisabled) => editor.value?.setEditable(!isDisabled),
);

watch(
    () => props.invalid,
    (isInvalid) => {
        editor.value?.view.dom.setAttribute('aria-invalid', isInvalid ? 'true' : 'false');
    },
    { immediate: true },
);

onBeforeUnmount(() => editor.value?.destroy());

interface ToolbarButton {
    key: string;
    icon: Component;
    isActive?: () => boolean;
    isDisabled?: () => boolean;
    run: () => void;
}

/**
 * Show the HTML as text, or put the edited text back into the editor.
 *
 * Leaving the source keeps only what the editor's extensions know, as the server would, and saves that.
 */
async function toggleSource(): Promise<void> {
    if (!editor.value) {
        return;
    }

    urlEditor.value = null;

    if (!sourceMode.value) {
        sourceHtml.value = editor.value.isEmpty ? '' : editor.value.getHTML();
        sourceMode.value = true;

        await nextTick();

        sourceInput.value?.focus();

        return;
    }

    editor.value.commands.setContent(sourceHtml.value, { emitUpdate: false });
    sourceMode.value = false;
    emit('update:modelValue', editor.value.isEmpty ? null : editor.value.getHTML());

    await nextTick();

    editor.value.commands.focus();
}

function updateSource(event: Event): void {
    sourceHtml.value = (event.target as HTMLTextAreaElement).value;
    emit('update:modelValue', sourceHtml.value.trim() === '' ? null : sourceHtml.value);
}

const chain = () => editor.value!.chain().focus();

const toolbarGroups = computed<ToolbarButton[][]>(() => [
    [
        { key: 'bold', icon: Bold, isActive: () => editor.value!.isActive('bold'), run: () => chain().toggleBold().run() },
        { key: 'italic', icon: Italic, isActive: () => editor.value!.isActive('italic'), run: () => chain().toggleItalic().run() },
        { key: 'underline', icon: Underline, isActive: () => editor.value!.isActive('underline'), run: () => chain().toggleUnderline().run() },
        { key: 'strike', icon: Strikethrough, isActive: () => editor.value!.isActive('strike'), run: () => chain().toggleStrike().run() },
        { key: 'code', icon: Code, isActive: () => editor.value!.isActive('code'), run: () => chain().toggleCode().run() },
    ],
    [
        { key: 'heading_2', icon: Heading2, isActive: () => editor.value!.isActive('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
        { key: 'heading_3', icon: Heading3, isActive: () => editor.value!.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
        { key: 'heading_4', icon: Heading4, isActive: () => editor.value!.isActive('heading', { level: 4 }), run: () => chain().toggleHeading({ level: 4 }).run() },
    ],
    [
        { key: 'bullet_list', icon: List, isActive: () => editor.value!.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
        { key: 'ordered_list', icon: ListOrdered, isActive: () => editor.value!.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
        { key: 'blockquote', icon: TextQuote, isActive: () => editor.value!.isActive('blockquote'), run: () => chain().toggleBlockquote().run() },
        { key: 'code_block', icon: SquareCode, isActive: () => editor.value!.isActive('codeBlock'), run: () => chain().toggleCodeBlock().run() },
        { key: 'horizontal_rule', icon: Minus, run: () => chain().setHorizontalRule().run() },
    ],
    [
        { key: 'link', icon: Link, isActive: () => editor.value!.isActive('link'), run: () => openUrlEditor('link') },
        ...(props.allowImages ? [{ key: 'image', icon: ImagePlus, run: () => openUrlEditor('image') }] : []),
    ],
    [
        { key: 'undo', icon: Undo2, isDisabled: () => !editor.value!.can().undo(), run: () => chain().undo().run() },
        { key: 'redo', icon: Redo2, isDisabled: () => !editor.value!.can().redo(), run: () => chain().redo().run() },
    ],
    [{ key: 'source', icon: CodeXml, isActive: () => sourceMode.value, run: toggleSource }],
]);

async function openUrlEditor(kind: 'link' | 'image'): Promise<void> {
    urlValue.value = kind === 'link' ? String(editor.value?.getAttributes('link').href ?? '') : '';
    urlEditor.value = kind;

    await nextTick();

    urlInput.value?.focus();
}

function closeUrlEditor(): void {
    urlEditor.value = null;
    editor.value?.commands.focus();
}

/**
 * Apply the typed address: a link on the selection, or a new image after it.
 * The server only keeps http, https, mailto, tel and relative links, and http, https and relative images.
 */
function applyUrl(): void {
    const url = urlValue.value.trim();

    if (urlEditor.value === 'image') {
        if (url !== '') {
            chain().insertContent({ type: 'image', attrs: { src: url } }).run();
        }

        urlEditor.value = null;

        return;
    }

    if (url === '') {
        removeLink();

        return;
    }

    chain().extendMarkRange('link').setLink({ href: url }).run();
    urlEditor.value = null;
}

function removeLink(): void {
    chain().extendMarkRange('link').unsetLink().run();
    urlEditor.value = null;
}
</script>

<template>
    <div
        class="overflow-hidden rounded-md border bg-surface text-sm text-ink focus-within:outline-2 focus-within:outline-accent"
        :class="invalid ? 'border-danger' : 'border-line'"
        data-rich-text-editor
    >
        <div v-if="editor && !disabled" role="toolbar" :aria-label="t('rich_text_toolbar', { field: label })" class="flex flex-wrap items-center gap-0.5 border-b border-line bg-raised p-1">
            <template v-for="(group, groupIndex) in toolbarGroups" :key="groupIndex">
                <span v-if="groupIndex > 0" class="mx-1 h-5 w-px bg-line" aria-hidden="true" />
                <button
                    v-for="button in group"
                    :key="button.key"
                    type="button"
                    :data-rich-text-action="button.key"
                    class="rounded p-1.5 text-muted hover:bg-surface hover:text-ink disabled:pointer-events-none disabled:opacity-40 aria-pressed:bg-accent-soft aria-pressed:text-accent"
                    :aria-label="t(`rich_text_${button.key}`)"
                    :title="t(`rich_text_${button.key}`)"
                    :aria-pressed="button.isActive ? button.isActive() : undefined"
                    :disabled="(sourceMode && button.key !== 'source') || button.isDisabled?.()"
                    @click="button.run"
                >
                    <component :is="button.icon" class="size-4" aria-hidden="true" />
                </button>
            </template>
        </div>

        <!-- Not a form: it sits inside the record form, and Enter must not save the record. -->
        <div v-if="urlEditor" class="flex flex-wrap items-center gap-2 border-b border-line bg-raised px-2 py-1.5" @keydown.esc.prevent="closeUrlEditor">
            <label :for="`${inputId}-url`" class="sr-only">{{ t(urlEditor === 'image' ? 'rich_text_image_url' : 'rich_text_link_url') }}</label>
            <input
                :id="`${inputId}-url`"
                ref="urlInput"
                v-model="urlValue"
                type="text"
                inputmode="url"
                :placeholder="t(urlEditor === 'image' ? 'rich_text_image_placeholder' : 'rich_text_link_placeholder')"
                class="min-w-0 flex-1 rounded border border-line bg-surface px-2 py-1 text-sm text-ink placeholder:text-muted"
                @keydown.enter.prevent="applyUrl"
            />
            <button type="button" class="cursor-pointer rounded bg-accent px-2.5 py-1 text-sm font-medium text-accent-ink hover:opacity-90" @click="applyUrl">
                {{ t(urlEditor === 'image' ? 'rich_text_image_insert' : 'rich_text_link_apply') }}
            </button>
            <button v-if="urlEditor === 'link' && editor?.isActive('link')" type="button" class="cursor-pointer rounded px-2.5 py-1 text-sm text-danger hover:bg-danger-soft" @click="removeLink">{{ t('rich_text_link_remove') }}</button>
            <button type="button" class="cursor-pointer rounded px-2.5 py-1 text-sm text-muted hover:bg-surface hover:text-ink" @click="closeUrlEditor">{{ t('cancel') }}</button>
        </div>

        <EditorContent v-show="!sourceMode" :editor="editor" class="admin-rich-text max-h-[32rem] overflow-y-auto px-3 py-2" :class="{ 'bg-canvas text-muted': disabled }" />
        <template v-if="sourceMode">
            <textarea
                ref="sourceInput"
                :value="sourceHtml"
                :aria-label="t('rich_text_source_label', { field: label })"
                :aria-describedby="[`${inputId}-source-help`, describedBy].filter(Boolean).join(' ')"
                :aria-invalid="invalid ? 'true' : 'false'"
                :disabled="disabled"
                spellcheck="false"
                rows="12"
                class="block max-h-[32rem] min-h-48 w-full resize-y bg-surface px-3 py-2 font-mono text-xs text-ink focus:outline-none"
                @input="updateSource"
            />
            <p :id="`${inputId}-source-help`" class="border-t border-line bg-raised px-3 py-1.5 text-xs text-muted">{{ t('rich_text_source_help') }}</p>
        </template>
    </div>
</template>
