<script setup lang="ts">
import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Stars over native radio buttons, so arrow keys and screen readers work as on any radio group.
 * The star is inline SVG, because field components cannot import an icon library.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

const STAR_PATH = 'm12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5-5.9-3.1-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z';

const max = computed(() => Number(props.field.meta.max ?? 5));
const rating = computed(() => Number(props.modelValue) || 0);
const hovered = ref(0);
const litStars = computed(() => hovered.value || rating.value);
const baseId = computed(() => props.inputId ?? `rating-${props.field.attribute}`);
const isEditable = computed(() => !props.field.readonly);

const starClasses = (star: number, lit: number): string => (star <= lit ? 'fill-current text-chart-3' : 'fill-none text-muted');

function hover(star: number): void {
    hovered.value = isEditable.value ? star : 0;
}
</script>

<template>
    <div
        v-if="mode === 'form'"
        :id="baseId"
        role="radiogroup"
        tabindex="-1"
        :aria-label="field.label"
        :aria-describedby="describedBy"
        :aria-invalid="invalid || undefined"
        class="flex min-h-9 items-center gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-accent"
        :class="{ 'outline outline-danger': invalid }"
    >
        <span class="inline-flex" @pointerleave="hover(0)">
            <label
                v-for="star in max"
                :key="star"
                class="relative rounded p-0.5 has-focus-visible:outline-2 has-focus-visible:outline-accent"
                :class="isEditable ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
                :title="t('rating_of', { count: star, max })"
                :data-rating-star="star"
                @pointerenter="hover(star)"
            >
                <input
                    type="radio"
                    class="sr-only"
                    :name="baseId"
                    :value="star"
                    :checked="star === rating"
                    :disabled="!isEditable"
                    :aria-label="t('rating_of', { count: star, max })"
                    @change="emit('update:modelValue', star)"
                />
                <svg viewBox="0 0 24 24" class="size-6 stroke-current stroke-[1.5]" :class="starClasses(star, litStars)" stroke-linejoin="round" aria-hidden="true"><path :d="STAR_PATH" /></svg>
            </label>
        </span>
        <span v-if="rating" class="text-sm text-muted" aria-hidden="true">{{ t('rating_of', { count: rating, max }) }}</span>
        <button
            v-if="rating && isEditable"
            type="button"
            class="rounded-md px-1.5 py-0.5 text-xs font-medium text-muted hover:bg-raised hover:text-ink"
            data-rating-clear
            @click="emit('update:modelValue', null)"
        >
            {{ t('clear') }}
        </button>
    </div>
    <span v-else-if="!rating" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="inline-flex" role="img" :aria-label="t('rating_of', { count: rating, max })" :title="t('rating_of', { count: rating, max })">
        <svg
            v-for="star in max"
            :key="star"
            viewBox="0 0 24 24"
            class="size-4 stroke-current stroke-[1.5]"
            :class="starClasses(star, rating)"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <path :d="STAR_PATH" />
        </svg>
    </span>
</template>
