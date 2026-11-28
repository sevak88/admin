<script setup lang="ts">
import { computed } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { contentLocales, mainContentLocale } from '@/lib/content';
import { t } from '@/lib/i18n';

/**
 * The content language control of the form and detail pages: a segmented group of
 * pressed buttons, and a select below `sm`. `labelledby` names the element labelling the group.
 */
const props = withDefaults(defineProps<{ labelledby: string; errorLocales?: string[] }>(), { errorLocales: () => [] });
const locale = defineModel<string>({ required: true });

const languages = Object.entries(contentLocales());
const mainLocale = mainContentLocale();

const options = computed(() =>
    languages.map(([code, name]) => ({
        value: code,
        label: props.errorLocales.includes(code) ? `${code.toUpperCase()} · ${t('language_has_errors')}` : `${code.toUpperCase()} · ${name}`,
    })),
);
</script>

<template>
    <div class="flex-none">
        <div role="group" :aria-labelledby="labelledby" class="hidden rounded-md border border-line bg-raised p-0.5 sm:inline-flex">
            <button
                v-for="[code, name] in languages"
                :key="code"
                type="button"
                :aria-pressed="locale === code"
                :title="code === mainLocale ? `${name} (${t('main_language')})` : name"
                class="inline-flex cursor-pointer items-center gap-1 rounded px-2.5 py-1 text-xs font-semibold uppercase focus-visible:outline-2 focus-visible:outline-accent"
                :class="locale === code ? 'bg-surface text-ink shadow-control' : 'text-muted hover:text-ink'"
                @click="locale = code"
            >
                <span aria-hidden="true">{{ code }}</span>
                <span class="sr-only">{{ name }}<template v-if="code === mainLocale">, {{ t('main_language') }}</template></span>
                <template v-if="errorLocales.includes(code)">
                    <span class="size-1.5 rounded-full bg-danger" aria-hidden="true" />
                    <span class="sr-only">{{ t('language_has_errors') }}</span>
                </template>
            </button>
        </div>
        <div class="w-32 sm:hidden">
            <AppSelect v-model="locale" :options="options" :aria-label="t('content_language')" :clearable="false" />
        </div>
    </div>
</template>
