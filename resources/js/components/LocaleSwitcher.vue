<script setup lang="ts">
import { Globe } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';

withDefaults(
    defineProps<{
        /** Below `sm`, show only the globe, the size of the topbar's icon buttons, and open the list to the left. */
        compact?: boolean;
    }>(),
    { compact: false },
);

const config = window.AdminConfig;
const localeForm = ref<HTMLFormElement>();
const selectedLocale = ref(config.locale);
const localeOptions = Object.entries(config.locales).map(([value, label]) => ({ value, label }));

/**
 * Post the choice as a normal form, because translations are sent with the page.
 */
async function changeLocale(locale: string | number | null | (string | number)[]): Promise<void> {
    selectedLocale.value = String(locale);

    await nextTick();

    localeForm.value?.submit();
}
</script>

<template>
    <form ref="localeForm" method="POST" :action="config.localeUrl" :class="compact ? 'flex-none sm:w-36' : 'w-36 max-w-[38vw]'">
        <input type="hidden" name="_token" :value="config.csrfToken" />
        <input type="hidden" name="locale" :value="selectedLocale" />
        <AppSelect
            :model-value="selectedLocale"
            :options="localeOptions"
            :clearable="false"
            :aria-label="t('language')"
            input-id="admin-locale"
            :align="compact ? 'end' : 'start'"
            :class="compact && 'max-sm:[&_[data-select-chevron]]:hidden max-sm:[&_[role=combobox]]:size-[2.375rem] max-sm:[&_[role=combobox]]:justify-center max-sm:[&_[role=combobox]]:px-0'"
            :title="compact ? t('language') : undefined"
            @update:model-value="changeLocale"
        >
            <template #trigger>
                <span class="flex items-center gap-2">
                    <Globe class="size-4 flex-none text-muted" aria-hidden="true" />
                    <span class="truncate" :class="compact && 'max-sm:sr-only'">{{ config.locales[selectedLocale] }}</span>
                </span>
            </template>
        </AppSelect>
    </form>
</template>
