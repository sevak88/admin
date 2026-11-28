<script setup lang="ts">
import { computed } from 'vue';
import { componentsInSlot } from '@/lib/parts';

defineOptions({ inheritAttrs: false });

const props = defineProps<{ name: string }>();

const components = computed(() => componentsInSlot(props.name));
</script>

<template>
    <component :is="component" v-for="(component, index) in components" :key="index" v-bind="$attrs" />
</template>
