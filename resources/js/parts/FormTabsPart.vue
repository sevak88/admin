<!-- The form's section menu. It is a vertical tab list on a tinted rail from the md breakpoint, and a dropdown below it. -->
<script setup lang="ts">
import { computed, nextTick } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';

interface FormTab {
    key: string;
    label: string;
    hasErrors: boolean;
}

const props = defineProps<{
    tabs: FormTab[];
    /** The key of the open tab. */
    active: string;
}>();

const emit = defineEmits<{ select: [key: string] }>();

const options = computed(() => props.tabs.map((tab) => ({ value: tab.key, label: tab.hasErrors ? `${tab.label} · ${t('tab_has_errors')}` : tab.label })));

/**
 * Arrow keys, Home and End move between tabs and open them, as the WAI-ARIA tabs pattern describes.
 */
async function onKeydown(event: KeyboardEvent, index: number): Promise<void> {
    const lastIndex = props.tabs.length - 1;
    const targets: Record<string, number> = {
        ArrowDown: index === lastIndex ? 0 : index + 1,
        ArrowRight: index === lastIndex ? 0 : index + 1,
        ArrowUp: index === 0 ? lastIndex : index - 1,
        ArrowLeft: index === 0 ? lastIndex : index - 1,
        Home: 0,
        End: lastIndex,
    };
    const target = targets[event.key];

    if (target === undefined) {
        return;
    }

    event.preventDefault();
    emit('select', props.tabs[target].key);
    await nextTick();
    document.getElementById(`tab-${props.tabs[target].key}`)?.focus();
}
</script>

<template>
    <nav :aria-label="t('form_sections')" class="rounded-t-lg bg-raised p-3 md:rounded-tr-none md:py-4">
        <div class="md:hidden">
            <AppSelect
                :model-value="active"
                :options="options"
                :aria-label="t('form_sections')"
                :clearable="false"
                @update:model-value="emit('select', String($event))"
            />
        </div>
        <p class="hidden px-3 pb-2 text-[0.6875rem] font-semibold tracking-wider text-muted uppercase md:block" aria-hidden="true">{{ t('form_sections') }}</p>
        <div role="tablist" aria-orientation="vertical" :aria-label="t('form_sections')" class="hidden flex-col gap-0.5 md:flex">
            <button
                v-for="(tab, index) in tabs"
                :id="`tab-${tab.key}`"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="active === tab.key"
                :aria-controls="`tab-panel-${tab.key}`"
                :tabindex="active === tab.key ? 0 : -1"
                class="flex w-full cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-left text-sm transition-colors focus-visible:outline-2 focus-visible:outline-accent"
                :class="
                    active === tab.key
                        ? 'bg-accent-soft font-semibold text-accent'
                        : 'font-medium text-muted hover:bg-line-soft hover:text-ink'
                "
                @click="emit('select', tab.key)"
                @keydown="onKeydown($event, index)"
            >
                <span class="min-w-0 flex-1 truncate">{{ tab.label }}</span>
                <template v-if="tab.hasErrors">
                    <span class="size-1.5 flex-none rounded-full bg-danger" aria-hidden="true" />
                    <span class="sr-only">{{ t('tab_has_errors') }}</span>
                </template>
            </button>
        </div>
    </nav>
</template>
