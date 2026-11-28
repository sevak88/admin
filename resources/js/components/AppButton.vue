<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';

const props = withDefaults(
    defineProps<{
        to?: RouteLocationRaw;
        variant?: 'primary' | 'secondary' | 'danger';
        type?: 'button' | 'submit';
        disabled?: boolean;
        /** Drops the border, for controls that stand off the page by their surface and shadow alone. */
        borderless?: boolean;
    }>(),
    { variant: 'secondary', type: 'button' },
);

const variantClasses = computed(() => [
    {
        primary: 'bg-accent text-accent-ink shadow-control hover:opacity-90',
        secondary: 'bg-surface text-ink shadow-control hover:bg-raised',
        danger: 'bg-surface text-danger shadow-control hover:bg-danger-soft',
    }[props.variant],
    props.borderless ? 'border-transparent' : props.variant === 'primary' ? 'border-accent' : 'border-line',
]);
</script>

<template>
    <RouterLink
        v-if="to"
        :to="to"
        class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors"
        :class="variantClasses"
    >
        <slot />
    </RouterLink>
    <button
        v-else
        :type="type"
        :disabled="disabled"
        class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
        :class="variantClasses"
    >
        <slot />
    </button>
</template>
