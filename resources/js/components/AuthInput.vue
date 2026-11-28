<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppPasswordInput from '@/components/AppPasswordInput.vue';
import { inputClasses } from '@/fields/styles';

/**
 * An auth page input, rendered with the same components and classes as the admin's fields.
 *
 * app.ts mounts it over a native input and passes that input's attributes, so
 * the Blade form posts the same names, and the page still works without JavaScript.
 */
const props = defineProps<{
    type: string;
    name: string;
    initialValue: string;
    inputId?: string;
    autocomplete?: string;
    required?: boolean;
    autofocus?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>();

const root = ref<HTMLElement>();
const value = ref(props.initialValue);

/** The autofocus attribute only works on page load, so focus an inserted input by hand. */
onMounted(() => {
    if (props.autofocus) {
        root.value?.querySelector('input')?.focus();
    }
});
</script>

<template>
    <div ref="root">
        <AppPasswordInput
            v-if="type === 'password'"
            v-model="value"
            :input-id="inputId"
            :name="name"
            :autocomplete="autocomplete"
            :required="required"
            :invalid="invalid"
            :described-by="describedBy"
        />
        <input
            v-else
            :id="inputId"
            v-model="value"
            :type="type"
            :name="name"
            :autocomplete="autocomplete"
            :required="required"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :class="inputClasses"
        />
    </div>
</template>
