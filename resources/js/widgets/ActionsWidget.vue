<!-- The quick actions: buttons for common tasks, such as creating a record or opening a list or page. -->
<script setup lang="ts">
import { computed } from 'vue';
import AppButton from '@/components/AppButton.vue';
import { icon } from '@/lib/icons';

interface ActionItem {
    label: string;
    icon: string;
    to: { type: 'create' | 'list'; resource: string } | { type: 'url'; url: string };
}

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

const items = computed(() => (props.widget.meta.items ?? []) as ActionItem[]);

function routeFor(item: ActionItem): Record<string, unknown> | null {
    if (item.to.type === 'url') {
        return null;
    }

    return { name: item.to.type === 'create' ? 'records.create' : 'records.index', params: { resource: item.to.resource } };
}

function urlFor(item: ActionItem): string {
    return item.to.type === 'url' ? item.to.url : '';
}
</script>

<template>
    <article class="flex h-full flex-col gap-3 rounded-lg bg-surface shadow-card p-4">
        <header class="flex min-w-0 items-center gap-2">
            <component :is="icon(widget.icon)" v-if="widget.icon" class="size-4 flex-none text-muted" aria-hidden="true" />
            <h2 class="truncate text-sm font-medium text-muted">{{ widget.label }}</h2>
        </header>
        <ul class="flex flex-wrap gap-2">
            <li v-for="(item, index) in items" :key="index">
                <AppButton v-if="routeFor(item)" :to="routeFor(item)!" :variant="item.to.type === 'create' ? 'primary' : 'secondary'">
                    <component :is="icon(item.icon)" class="size-4" aria-hidden="true" />
                    {{ item.label }}
                </AppButton>
                <a
                    v-else
                    :href="urlFor(item)"
                    class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control transition-colors hover:bg-raised"
                >
                    <component :is="icon(item.icon)" class="size-4" aria-hidden="true" />
                    {{ item.label }}
                </a>
            </li>
        </ul>
        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
