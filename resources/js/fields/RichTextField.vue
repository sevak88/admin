<script setup lang="ts">
import { computed, defineAsyncComponent, h } from 'vue';
import { loadRichTextEditor } from '@/lib/editor';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

/**
 * Each editor is a separate file in dist/, so screens without a rich text form never download one,
 * and a form only downloads the editors its fields use. RichText::editor() picks it, TipTap by default.
 *
 * This field cannot be published with admin:publish, because it depends on those files.
 */
const RichTextEditor = defineAsyncComponent({
    loader: () => loadRichTextEditor(typeof props.field.meta.editor === 'string' ? props.field.meta.editor : undefined),
    loadingComponent: {
        render: () => h('div', { class: 'h-48 animate-pulse rounded-md border border-line bg-raised motion-reduce:animate-none', 'aria-busy': 'true' }),
    },
    errorComponent: {
        render: () => h('p', { role: 'alert', class: 'rounded-md border border-danger bg-danger-soft px-3 py-2 text-sm text-danger' }, t('rich_text_unavailable')),
    },
    delay: 0,
});

const html = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null));

/**
 * HTML for the detail page. Lazy images keep their real address in data-src, so show that instead of the placeholder.
 */
const detailHtml = computed(() => {
    if (html.value === null || !html.value.includes('data-src')) {
        return html.value;
    }

    const document = new DOMParser().parseFromString(html.value, 'text/html');

    document.querySelectorAll('img[data-src]').forEach((image) => image.setAttribute('src', image.getAttribute('data-src') ?? ''));

    return document.body.innerHTML;
});

/** Plain text for the list. DOMParser never runs scripts or loads images from the markup. */
const excerpt = computed(() => {
    if (html.value === null) {
        return null;
    }

    const text = (new DOMParser().parseFromString(html.value, 'text/html').body.textContent ?? '').replace(/\s+/g, ' ').trim();

    return text.length > 120 ? `${text.slice(0, 120)}…` : text;
});
</script>

<template>
    <RichTextEditor
        v-if="mode === 'form'"
        :model-value="html"
        :input-id="inputId"
        :label="field.label"
        :described-by="describedBy"
        :invalid="invalid"
        :disabled="field.readonly"
        :allow-images="field.meta.images === true"
        :full-html="field.meta.fullHtml === true"
        :attributes="(field.meta.attributes as Record<string, string[]> | undefined) ?? {}"
        @update:model-value="emit('update:modelValue', $event)"
    />
    <span v-else-if="html === null" class="text-muted">{{ t('empty') }}</span>
    <span v-else-if="mode === 'index'">{{ excerpt }}</span>
    <!-- The server sanitizes this HTML whenever it sends it, see RichText::resolve(). -->
    <div v-else class="admin-rich-text" v-html="detailHtml" />
</template>
