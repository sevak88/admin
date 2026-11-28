<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import { t } from '@/lib/i18n';
</script>

<template>
    <div class="max-w-prose">
        <h1 class="text-xl font-semibold">{{ t('not_found_heading') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ t('not_found_body') }}</p>
        <div class="mt-4"><AppButton to="/">{{ t('go_home') }}</AppButton></div>
    </div>
</template>
