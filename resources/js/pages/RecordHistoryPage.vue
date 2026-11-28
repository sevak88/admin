<script setup lang="ts">
import { ArrowLeft } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import AuditHistory from '@/components/AuditHistory.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { currentRecordTitle, useResource } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import type { AdminRecord } from '@/types';

/**
 * A record's history from Resource::audit(), on its own page, opened from the History button on the record's page.
 */
const route = useRoute();
const uriKey = computed(() => String(route.params.resource));
const recordId = computed(() => String(route.params.id));
const resource = useResource(() => uriKey.value);

const record = ref<AdminRecord | null>(null);
const loadError = ref<string | null>(null);

async function loadRecord(): Promise<void> {
    record.value = null;
    loadError.value = null;
    currentRecordTitle.value = null;

    try {
        record.value = await api.record(uriKey.value, recordId.value);
        currentRecordTitle.value = record.value.title;
    } catch (error) {
        loadError.value = (error as ApiError).message;
    }
}

watch([uriKey, recordId], loadRecord, { immediate: true });
</script>

<template>
    <NotFoundPage v-if="!resource" />
    <div v-else class="max-w-4xl">
        <RouterLink :to="{ name: 'records.show', params: { resource: uriKey, id: recordId } }" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink">
            <ArrowLeft class="size-4" aria-hidden="true" />
            {{ record ? t('back_to', { name: record.title }) : t('back_to', { name: resource.singular_label.toLowerCase() }) }}
        </RouterLink>

        <p v-if="loadError" role="alert" class="mt-4 text-sm text-danger">{{ loadError }}</p>
        <p v-else-if="!record" class="mt-4 text-sm text-muted" role="status">{{ t('loading_named', { name: resource.singular_label.toLowerCase() }) }}</p>
        <p v-else-if="!record.abilities.audit" role="alert" class="mt-4 text-sm text-danger">{{ t('error_forbidden') }}</p>

        <template v-else>
            <h1 class="mt-3 text-2xl font-semibold tracking-tight break-words">{{ t('audit_page_heading', { title: record.title }) }}</h1>
            <AuditHistory :resource="resource" :record-id="record.id" />
        </template>
    </div>
</template>
