<!-- The whole dashboard, the admin's home and the page shown after login. It welcomes the admin user, then shows the widgets from the host's Dashboard class. -->
<script setup lang="ts">
import AppSlot from '@/components/AppSlot.vue';
import AppWidgetGrid from '@/components/AppWidgetGrid.vue';
import { t } from '@/lib/i18n';

interface Widget {
    key: string;
    label: string;
    component: string;
    width: string;
    help: string | null;
    icon: string | null;
    refresh_seconds: number | null;
    has_data: boolean;
    meta: Record<string, unknown>;
}

defineProps<{
    appName: string;
    /** The logged-in admin's name, or null when the user has none. */
    userName: string | null;
    /** Whether the user can list any resource, so the page can explain an empty menu. */
    hasResources: boolean;
    /** The widgets the user may see, in order. Each loads its own data. */
    widgets: Widget[];
    /** True while the widget list loads. */
    loading: boolean;
    /** Why the widget list failed to load, or null. */
    error: string | null;
}>();
</script>

<template>
    <div class="flex flex-col gap-8">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-prose">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ userName ? t('dashboard_welcome_named', { name: userName }) : t('dashboard_welcome') }}
                </h1>
                <p class="mt-1 text-sm text-muted">{{ t('dashboard_intro', { app: appName }) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <AppSlot name="dashboard.actions" />
            </div>
        </header>

        <AppSlot name="dashboard.start" />

        <p v-if="error" role="alert" class="rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ error }}</p>

        <div v-else-if="loading" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4" :aria-label="t('dashboard_loading')" role="status">
            <span v-for="index in 4" :key="index" class="h-28 animate-pulse rounded-lg bg-line motion-reduce:animate-none" />
        </div>

        <AppWidgetGrid v-else-if="widgets.length" :widgets="widgets" />

        <section v-if="!hasResources" class="max-w-prose rounded-lg border border-dashed border-line px-4 py-6">
            <h2 class="font-semibold">{{ t('nothing_heading') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ t('nothing_body') }}</p>
        </section>

        <AppSlot name="dashboard.end" />
    </div>
</template>
