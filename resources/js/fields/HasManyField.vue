<script setup lang="ts">
import { useRoute } from 'vue-router';
import RelatedRecords from '@/components/RelatedRecords.vue';
import type { FieldProps } from '@/types';

/**
 * The detail page shows this field in its own panel, because `meta.panel` is set. It is never in a list or a form.
 *
 * It cannot be published with admin:publish, because it uses the internal RelatedRecords component.
 */
defineProps<FieldProps>();

const route = useRoute();
</script>

<template>
    <RelatedRecords
        v-if="mode === 'detail'"
        :field="field"
        :parent-uri-key="String(route.params.resource)"
        :parent-id="String(route.params.id)"
        :parent-key="modelValue"
        :parent-title="typeof displayValue === 'string' ? displayValue : ''"
    />
</template>
