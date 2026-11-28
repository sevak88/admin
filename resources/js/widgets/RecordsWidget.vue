<!-- The record list: a few of a resource's records in its list columns, with links to each record and to the full list. -->
<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AppFieldValue from '@/components/AppFieldValue.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

/** A list column, as the resource's field definitions describe it. */
interface Column {
    attribute: string;
    label: string;
    component: string;
    sortable: boolean;
    searchable: boolean;
    readonly: boolean;
    translatable: boolean;
    help: string | null;
    default: unknown;
    tab: string | null;
    visibility: Record<'index' | 'detail' | 'create' | 'update', boolean>;
    required: Record<'create' | 'update', boolean>;
    meta: Record<string, unknown>;
}

interface ListedRecord {
    id: string | number;
    title: string;
    fields: Record<string, unknown>;
    labels: Record<string, string | Record<string, string>>;
    abilities: { view: boolean; update: boolean; delete: boolean };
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

const emit = defineEmits<{ 'update:params': [params: Record<string, string>]; retry: [] }>();

const meta = computed(() => props.widget.meta as { resource: string; resource_label: string; links_to_list: boolean });
const columns = computed(() => (props.data?.columns ?? []) as Column[]);
const records = computed(() => (props.data?.records ?? null) as ListedRecord[] | null);
</script>

<template>
    <article class="flex h-full flex-col gap-3 rounded-lg bg-surface shadow-card p-4" :aria-busy="loading">
        <header class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2">
                <component :is="icon(widget.icon)" v-if="widget.icon" class="size-4 flex-none text-muted" aria-hidden="true" />
                <h2 class="truncate text-sm font-medium text-muted">{{ widget.label }}</h2>
            </div>
            <RouterLink
                v-if="meta.links_to_list"
                :to="{ name: 'records.index', params: { resource: meta.resource } }"
                class="inline-flex flex-none items-center gap-1 text-sm font-medium text-accent hover:underline"
            >
                {{ t('records_view_all') }}
                <span class="sr-only">{{ meta.resource_label }}</span>
                <component :is="icon('arrow-right')" class="size-3.5" aria-hidden="true" />
            </RouterLink>
        </header>

        <div v-if="error" role="alert" class="flex flex-wrap items-center gap-2 text-sm text-danger">
            <span>{{ t('widget_failed') }}</span>
            <button type="button" class="font-medium underline underline-offset-2 hover:no-underline" @click="emit('retry')">{{ t('widget_retry') }}</button>
        </div>

        <div v-else-if="!records" class="flex flex-col gap-2.5" aria-hidden="true">
            <span v-for="index in 4" :key="index" class="h-5 animate-pulse rounded bg-line motion-reduce:animate-none" />
        </div>

        <p v-else-if="!records.length" class="rounded-md bg-raised px-3 py-6 text-center text-sm text-muted">{{ t('records_empty') }}</p>

        <div v-else class="relative -mx-4 overflow-x-auto" :class="{ 'opacity-60 transition-opacity': loading }">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-line text-left text-[0.6875rem] font-semibold tracking-wider text-muted uppercase">
                        <th v-for="column in columns" :key="column.attribute" scope="col" class="px-4 py-2 font-medium first:pl-4">{{ column.label }}</th>
                        <th scope="col" class="w-12 px-4 py-2"><span class="sr-only">{{ t('records_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="record in records" :key="record.id" class="hover:bg-raised">
                        <td v-for="column in columns" :key="column.attribute" class="max-w-56 truncate px-4 py-2 text-ink">
                            <AppFieldValue :field="column" :value="record.fields[column.attribute]" :display-value="record.labels[column.attribute]" />
                        </td>
                        <td class="px-4 py-2 text-right">
                            <RouterLink
                                v-if="record.abilities.view"
                                :to="{ name: 'records.show', params: { resource: meta.resource, id: record.id } }"
                                class="inline-flex rounded-md p-1 text-muted hover:bg-surface hover:text-ink"
                                :aria-label="t('view_record', { title: record.title })"
                                :title="t('view_record', { title: record.title })"
                            >
                                <component :is="icon('eye')" class="size-4" aria-hidden="true" />
                            </RouterLink>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
