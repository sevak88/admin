<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '@/lib/api';
import { resolvePart } from '@/lib/parts';
import { resources, userName } from '@/lib/state';
import DashboardPart from '@/parts/DashboardPart.vue';
import type { WidgetDefinition } from '@/types';

const config = window.AdminConfig;
const dashboard = resolvePart('dashboard', DashboardPart);
const widgets = ref<WidgetDefinition[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);
const router = useRouter();

onMounted(async () => {
    // Without the dashboard, home opens the first resource. With no resource either, the empty dashboard explains why.
    if (!config.dashboard) {
        const firstResource = resources.value[0];

        if (firstResource) {
            await router.replace({ name: 'records.index', params: { resource: firstResource.uri_key } });
        }

        loading.value = false;

        return;
    }

    try {
        widgets.value = await api.dashboard();
    } catch (failure) {
        error.value = (failure as Error).message;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <component
        :is="dashboard"
        :app-name="config.appName"
        :user-name="userName"
        :has-resources="resources.length > 0"
        :widgets="widgets"
        :loading="loading"
        :error="error"
    />
</template>
