<!-- The note: a block of text with headings, lists and links, such as a welcome or team notices, optionally tinted. -->
<script setup lang="ts">
import { computed } from 'vue';
import { icon } from '@/lib/icons';

interface Widget {
    key: string;
    label: string;
    help: string | null;
    icon: string | null;
    meta: Record<string, unknown>;
}

const props = defineProps<{
    widget: Widget;
    data: Record<string, unknown> | null;
    loading: boolean;
    error: string | null;
    params: Record<string, string>;
}>();

/** Tints per palette colour, matching Select::BADGE_COLORS. */
const toneClasses: Record<string, string> = {
    gray: 'border-line bg-raised',
    blue: 'border-accent/30 bg-accent-soft',
    green: 'border-success/30 bg-success-soft',
    red: 'border-danger/30 bg-danger-soft',
    amber: 'border-warning/30 bg-warning-soft',
    purple: 'border-violet/30 bg-violet-soft',
};

const meta = computed(() => props.widget.meta as { html: string | null; color: string | null });
</script>

<template>
    <article class="flex h-full flex-col gap-2 rounded-lg border p-4" :class="toneClasses[meta.color ?? ''] ?? 'border-line bg-surface'">
        <header class="flex min-w-0 items-center gap-2">
            <component :is="icon(widget.icon)" v-if="widget.icon" class="size-4 flex-none text-muted" aria-hidden="true" />
            <h2 class="truncate text-sm font-medium text-ink">{{ widget.label }}</h2>
        </header>
        <!-- The server cleans this HTML with the rich text allow-list, in Note::meta(). -->
        <div v-if="meta.html" class="admin-rich-text text-sm text-ink" v-html="meta.html" />
        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
