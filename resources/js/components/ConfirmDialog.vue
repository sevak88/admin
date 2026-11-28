<script setup lang="ts">
import { CircleHelp, TriangleAlert } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import AppButton from '@/components/AppButton.vue';
import { t } from '@/lib/i18n';

const props = defineProps<{
    open: boolean;
    title: string;
    confirmLabel: string;
    busy?: boolean;
    /** Danger for deletes and destructive actions, the default. Neutral for other confirmations. */
    tone?: 'danger' | 'neutral';
}>();

const emit = defineEmits<{ confirm: []; cancel: [] }>();
const dialog = ref<HTMLDialogElement>();

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            dialog.value?.showModal();
        } else {
            dialog.value?.close();
        }
    },
);
</script>

<template>
    <!-- Resets wrapping and alignment, because a list row's actions cell, which holds it, sets nowrap and right alignment. -->
    <dialog
        ref="dialog"
        class="m-auto w-full max-w-sm rounded-lg border border-line bg-surface p-6 text-left font-normal whitespace-normal text-ink shadow-overlay"
        @cancel.prevent="emit('cancel')"
    >
        <div class="flex items-center gap-3">
            <span v-if="tone === 'neutral'" class="flex size-9 flex-none items-center justify-center rounded-full bg-accent-soft text-accent">
                <CircleHelp class="size-5" aria-hidden="true" />
            </span>
            <span v-else class="flex size-9 flex-none items-center justify-center rounded-full bg-danger-soft text-danger">
                <TriangleAlert class="size-5" aria-hidden="true" />
            </span>
            <h2 class="text-base font-semibold">{{ title }}</h2>
        </div>
        <div class="mt-2 text-sm text-muted"><slot /></div>
        <div class="mt-5 flex justify-end gap-2">
            <AppButton @click="emit('cancel')">{{ t('cancel') }}</AppButton>
            <AppButton :variant="tone === 'neutral' ? 'primary' : 'danger'" :disabled="busy" @click="emit('confirm')">{{ confirmLabel }}</AppButton>
        </div>
    </dialog>
</template>
