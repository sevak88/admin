<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { WidgetDefinition } from '@/types';
import { resolveWidget } from '@/widgets/registry';

/**
 * Loads one widget's data and renders its component, so widget components only draw.
 *
 * It owns the viewer's choices, reloads when they change, and refreshes on the widget's
 * interval while the browser tab is visible. Answers to older requests are ignored.
 */
const props = defineProps<{ widget: WidgetDefinition }>();

const component = computed(() => resolveWidget(props.widget.component));
const data = ref<Record<string, unknown> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const params = ref<Record<string, string>>({});

let latestRequest = 0;
let refreshTimer: number | undefined;

async function load(): Promise<void> {
    const request = ++latestRequest;

    loading.value = true;
    error.value = null;

    try {
        const result = await api.widgetData(props.widget.key, params.value);

        if (request === latestRequest) {
            data.value = result;
        }
    } catch (failure) {
        if (request === latestRequest) {
            error.value = (failure as Error).message;
        }
    } finally {
        if (request === latestRequest) {
            loading.value = false;
        }
    }
}

function updateParams(next: Record<string, string>): void {
    params.value = next;
    void load();
}

onMounted(() => {
    // Widgets drawn only from meta, such as text, have nothing to load.
    if (!props.widget.has_data) {
        return;
    }

    void load();

    if (props.widget.refresh_seconds) {
        refreshTimer = window.setInterval(() => {
            if (!document.hidden && !loading.value) {
                void load();
            }
        }, props.widget.refresh_seconds * 1000);
    }
});

onBeforeUnmount(() => {
    window.clearInterval(refreshTimer);
    latestRequest++;
});
</script>

<template>
    <component
        :is="component"
        v-if="component"
        :widget="widget"
        :data="data"
        :loading="loading"
        :error="error"
        :params="params"
        @update:params="updateParams"
        @retry="load"
    />
    <p v-else role="alert" class="rounded-lg border border-dashed border-line px-4 py-3 text-sm text-muted">
        {{ t('widget_unknown', { name: widget.label, component: widget.component }) }}
    </p>
</template>
