<!-- The top of a list. It has the resource name, the record count, the standalone actions, the Export button and the Create button. -->
<script setup lang="ts">
import AppActions from '@/components/AppActions.vue';
import AppButton from '@/components/AppButton.vue';
import AppExport from '@/components/AppExport.vue';
import AppSlot from '@/components/AppSlot.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface ActionDefinition {
    key: string;
    label: string;
    icon: string | null;
    confirm: string | null;
    destructive: boolean;
    url: string | null;
    new_tab: boolean;
}

interface ExportDefinition {
    formats: { key: string; label: string }[];
    max_rows: number;
}

interface Resource {
    uri_key: string;
    label: string;
    singular_label: string;
    abilities: Record<string, boolean>;
    actions?: ActionDefinition[];
    export?: ExportDefinition | null;
}

withDefaults(
    defineProps<{
        resource: Resource;
        /** The number of matching records, or null while the first page loads. */
        total: number | null;
        loading: boolean;
        /** The list's query, which an export repeats: search, filters, sort, page and page size. */
        query?: URLSearchParams | null;
        /** The number of rows on the visible page, for the export's "This page" choice. */
        visibleCount?: number;
    }>(),
    { query: null, visibleCount: 0 },
);

/** action-done follows a standalone action that may have changed records, so the list reloads. */
defineEmits<{ 'action-done': [] }>();
</script>

<template>
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">{{ resource.label }}</h1>
            <span v-if="total !== null" class="rounded bg-raised px-2 py-0.5 text-xs font-medium text-muted ring-1 ring-line">{{ total }}</span>
            <span v-else-if="loading" class="h-5 w-8 animate-pulse rounded-full bg-line motion-reduce:animate-none" aria-hidden="true" />
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <AppSlot name="index.actions" :resource="resource" />
            <AppActions :actions="resource.actions ?? []" :uri-key="resource.uri_key" @done="$emit('action-done')" />
            <AppExport
                v-if="resource.export && query"
                :uri-key="resource.uri_key"
                :label="resource.label"
                :definition="resource.export"
                :query="query"
                :visible-count="visibleCount"
                :total="total"
            />
            <AppButton
                v-if="resource.abilities.create"
                variant="primary"
                :to="{ name: 'records.create', params: { resource: resource.uri_key } }"
            >
                <component :is="icon('plus')" class="size-4" aria-hidden="true" />
                {{ t('create_named', { name: resource.singular_label.toLowerCase() }) }}
            </AppButton>
        </div>
    </header>
</template>
