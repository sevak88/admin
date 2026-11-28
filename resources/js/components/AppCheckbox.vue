<script setup lang="ts">
import { Check, Minus } from 'lucide-vue-next';
import { computed, useAttrs } from 'vue';

/**
 * The admin's checkbox: a native input, kept for keyboards, labels and screen readers,
 * drawn as a box in the admin's colours. Attributes such as `id`, `name` and `aria-label`
 * go to the input, and `class` to the outer box, so it can be placed like an input.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ modelValue?: boolean; indeterminate?: boolean; disabled?: boolean }>(), {
    modelValue: false,
    indeterminate: false,
    disabled: false,
});

const emit = defineEmits<{ 'update:modelValue': [checked: boolean] }>();

const attrs = useAttrs();
const inputAttrs = computed(() => {
    const { class: _class, style: _style, ...rest } = attrs;

    return rest;
});
const isMarked = computed(() => props.modelValue || props.indeterminate);
</script>

<template>
    <span class="relative inline-flex size-4 flex-none" :class="attrs.class" :style="attrs.style as string | undefined">
        <input
            v-bind="inputAttrs"
            type="checkbox"
            class="peer absolute inset-0 m-0 size-full cursor-pointer opacity-0 disabled:cursor-not-allowed"
            :checked="modelValue"
            :indeterminate="indeterminate"
            :disabled="disabled"
            @change="emit('update:modelValue', ($event.target as HTMLInputElement).checked)"
        />
        <span
            class="pointer-events-none flex size-4 items-center justify-center rounded border-[1.5px] shadow-control transition-colors peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:opacity-50"
            :class="isMarked ? 'border-accent bg-accent text-accent-ink' : 'border-muted/60 bg-surface peer-hover:border-accent'"
            aria-hidden="true"
        >
            <Minus v-if="indeterminate" class="size-3" :stroke-width="3.5" />
            <Check v-else-if="modelValue" class="size-3" :stroke-width="3.5" />
        </span>
    </span>
</template>
