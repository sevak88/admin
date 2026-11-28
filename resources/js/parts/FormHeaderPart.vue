<!-- The heading of the create and edit forms. -->
<script setup lang="ts">
import AppSlot from '@/components/AppSlot.vue';

interface Resource {
    uri_key: string;
    label: string;
    singular_label: string;
}

defineProps<{
    resource: Resource;
    heading: string;
    /** The record's route key on the edit form, or null on the create form. */
    recordId: string | number | null;
}>();
</script>

<template>
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>
        <AppSlot name="form.header" :resource="resource" :record-id="recordId" />
    </header>
</template>
