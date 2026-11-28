<!-- The StarRating field: a row of stars to click on forms, and filled stars on lists and record pages. -->
<script setup>
import { computed } from 'vue';

const props = defineProps({
    field: { type: Object, required: true },
    mode: { type: String, required: true },
    modelValue: { type: null, default: null },
    inputId: { type: String, default: undefined },
    describedBy: { type: String, default: undefined },
    invalid: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const { icon, t } = window.Admin;
const Star = icon('star');

const max = computed(() => props.field.meta.max ?? 5);
const rating = computed(() => Number(props.modelValue) || 0);
const label = (text, count) => text.replace(':count', count).replace(':max', max.value);

/** Clicking the current rating again clears it. */
function choose(stars) {
    emit('update:modelValue', stars === rating.value ? null : stars);
}
</script>

<template>
    <div
        v-if="mode === 'form'"
        :id="inputId"
        role="radiogroup"
        class="admin-stars admin-stars--form"
        :aria-describedby="describedBy"
        :aria-invalid="invalid || undefined"
    >
        <button
            v-for="stars in max"
            :key="stars"
            type="button"
            role="radio"
            class="admin-stars__button"
            :aria-checked="stars === rating"
            :aria-label="label(field.meta.labels.star, stars)"
            :title="label(field.meta.labels.star, stars)"
            :disabled="field.readonly"
            @click="choose(stars)"
        >
            <component :is="Star" class="admin-stars__star" :class="{ 'admin-stars__star--on': stars <= rating }" aria-hidden="true" />
        </button>
        <span v-if="rating" class="admin-stars__text">{{ label(field.meta.labels.rating, rating) }}</span>
    </div>
    <span v-else-if="rating" class="admin-stars" role="img" :aria-label="label(field.meta.labels.rating, rating)">
        <component :is="Star" v-for="stars in max" :key="stars" class="admin-stars__star" :class="{ 'admin-stars__star--on': stars <= rating }" aria-hidden="true" />
    </span>
    <span v-else>{{ t('empty') }}</span>
</template>

<style>
.admin-stars {
    display: inline-flex;
    align-items: center;
    gap: 0.125rem;
}

.admin-stars__button {
    display: inline-flex;
    padding: 0.25rem;
    border-radius: 0.375rem;
    cursor: pointer;
}

.admin-stars__button:hover:not(:disabled) .admin-stars__star {
    color: var(--admin-accent);
}

.admin-stars__button:focus-visible {
    outline: 2px solid var(--admin-accent);
}

.admin-stars__star {
    width: 1.125rem;
    height: 1.125rem;
    color: var(--admin-muted);
}

.admin-stars--form .admin-stars__star {
    width: 1.5rem;
    height: 1.5rem;
}

.admin-stars__star--on {
    color: #f59e0b;
    fill: currentColor;
}

.admin-stars__text {
    margin-left: 0.5rem;
    font-size: 0.875rem;
    color: var(--admin-muted);
}
</style>
