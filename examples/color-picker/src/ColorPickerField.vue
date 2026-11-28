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

const { inputClasses, t } = window.Admin;
const hasValue = computed(() => typeof props.modelValue === 'string' && props.modelValue !== '');
</script>

<template>
    <div v-if="mode === 'form'" class="color-picker">
        <input
            :id="inputId"
            type="color"
            class="color-picker__input"
            :value="hasValue ? modelValue : '#000000'"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            @input="emit('update:modelValue', $event.target.value)"
        />
        <input
            type="text"
            :class="inputClasses"
            :value="modelValue ?? ''"
            :disabled="field.readonly"
            :aria-label="field.label"
            @input="emit('update:modelValue', $event.target.value || null)"
        />
    </div>
    <span v-else-if="hasValue" class="color-picker">
        <span class="color-picker__swatch" :style="{ backgroundColor: modelValue }" aria-hidden="true" />
        {{ modelValue }}
    </span>
    <span v-else>{{ t('empty') }}</span>
</template>

<style>
.color-picker {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

div.color-picker {
    display: flex;
}

.color-picker__input {
    width: 2.5rem;
    height: 2.25rem;
    flex: none;
    cursor: pointer;
}

.color-picker__swatch {
    width: 1rem;
    height: 1rem;
    border: 1px solid var(--admin-line);
    border-radius: 0.25rem;
}
</style>
