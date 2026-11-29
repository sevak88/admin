<script setup lang="ts">
import { Minus, Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { t } from '@/lib/i18n';

/**
 * A titled group of fields on the form, from a Section. Its body uses v-show, so closed inputs keep their state and are still sent.
 */
const props = defineProps<{
    id: string;
    label: string;
    description: string | null;
    collapsible: boolean;
    collapsed: boolean;
    headingLevel: number;
    /** Attributes of the fields inside, to tell whether a save failed here. */
    attributes: string[];
    /** The form's errors by key, replaced on every save. */
    errors: Readonly<Record<string, string[]>>;
}>();

const isOpen = ref(!props.collapsed);
const hasErrors = computed(() => Object.keys(props.errors).some((key) => props.attributes.includes(key.split('.')[0])));

/** A failed save opens the section, so its messages show and error links can focus them. */
watch(
    () => props.errors,
    () => {
        if (hasErrors.value) {
            isOpen.value = true;
        }
    },
);
</script>

<template>
    <section class="rounded-lg border border-line" :aria-labelledby="`${id}-heading`" :data-form-section="id" @admin-reveal="isOpen = true">
        <div class="rounded-t-lg bg-raised" :class="isOpen ? 'border-b border-line' : 'rounded-b-lg'">
            <component :is="`h${headingLevel}`" :id="`${id}-heading`" class="text-sm font-semibold">
                <button
                    v-if="collapsible"
                    type="button"
                    class="flex w-full cursor-pointer items-center gap-3 rounded-lg px-4 py-3 text-left hover:text-accent"
                    :aria-expanded="isOpen"
                    :aria-controls="`${id}-body`"
                    data-form-section-toggle
                    @click="isOpen = !isOpen"
                >
                    <span class="min-w-0 flex-1">{{ label }}</span>
                    <span v-if="!isOpen && hasErrors" class="flex items-center gap-1.5 text-xs font-medium text-danger">
                        <span class="size-1.5 rounded-full bg-danger" aria-hidden="true" />
                        {{ t('repeater_item_has_errors') }}
                    </span>
                    <component :is="isOpen ? Minus : Plus" class="size-4 flex-none text-muted" aria-hidden="true" />
                </button>
                <span v-else class="block px-4 py-3">{{ label }}</span>
            </component>
        </div>
        <div v-show="isOpen" :id="`${id}-body`" class="flex flex-col gap-6 p-4 sm:p-5">
            <p v-if="description" class="-mb-2 text-sm text-muted">{{ description }}</p>
            <slot />
        </div>
    </section>
</template>
