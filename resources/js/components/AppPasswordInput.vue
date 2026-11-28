<script setup lang="ts">
import { ref } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        inputId?: string;
        /** Form field name, for auth pages that post a normal form. */
        name?: string;
        autocomplete?: string;
        placeholder?: string;
        describedBy?: string;
        disabled?: boolean;
        invalid?: boolean;
        required?: boolean;
        /** Length of generated passwords, or null to hide the generate button. */
        generatorLength?: number | null;
    }>(),
    { autocomplete: 'new-password', generatorLength: null },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const isRevealed = ref(false);

const characterGroups = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#$%^&*-_=+?'];

/**
 * Pick a random index below the limit, discarding values that would favour low indexes.
 */
function randomIndex(limit: number): number {
    const values = new Uint32Array(1);
    const ceiling = Math.floor(0x100000000 / limit) * limit;

    do {
        crypto.getRandomValues(values);
    } while (values[0] >= ceiling);

    return values[0] % limit;
}

/**
 * Build a password with at least one character from each group, so common strength rules pass.
 */
function generatePassword(length: number): string {
    const allCharacters = characterGroups.join('');
    const characters = characterGroups.map((group) => group[randomIndex(group.length)]);

    while (characters.length < length) {
        characters.push(allCharacters[randomIndex(allCharacters.length)]);
    }

    for (let index = characters.length - 1; index > 0; index--) {
        const swapIndex = randomIndex(index + 1);

        [characters[index], characters[swapIndex]] = [characters[swapIndex], characters[index]];
    }

    return characters.join('');
}

function fillGenerated(): void {
    if (props.generatorLength === null) {
        return;
    }

    isRevealed.value = true;
    emit('update:modelValue', generatePassword(props.generatorLength));
}
</script>

<template>
    <div class="relative">
        <input
            :id="inputId"
            :name="name"
            :type="isRevealed ? 'text' : 'password'"
            :value="modelValue"
            :disabled="disabled"
            :required="required"
            :placeholder="placeholder"
            :autocomplete="autocomplete"
            autocapitalize="off"
            spellcheck="false"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :class="[inputClasses, generatorLength === null ? 'pr-10' : 'pr-18']"
            @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        />
        <div class="absolute inset-y-0 right-1 flex items-center gap-0.5">
            <button
                v-if="generatorLength !== null"
                type="button"
                data-password-generate
                class="rounded p-1.5 text-muted hover:bg-raised hover:text-ink disabled:pointer-events-none disabled:opacity-50"
                :disabled="disabled"
                :aria-label="t('generate_password')"
                :title="t('generate_password')"
                @click="fillGenerated"
            >
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 18.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.2 1.2 0 0 0 1.72 0L21.64 5.36a1.2 1.2 0 0 0 0-1.72" />
                    <path d="m14 7 3 3" />
                    <path d="M5 6v4" />
                    <path d="M19 14v4" />
                    <path d="M10 2v2" />
                    <path d="M7 8H3" />
                    <path d="M21 16h-4" />
                    <path d="M11 3H9" />
                </svg>
            </button>
            <button
                type="button"
                data-password-toggle
                class="rounded p-1.5 text-muted hover:bg-raised hover:text-ink"
                :aria-label="isRevealed ? t('hide_password') : t('show_password')"
                :title="isRevealed ? t('hide_password') : t('show_password')"
                :aria-pressed="isRevealed"
                :aria-controls="inputId"
                @click="isRevealed = !isRevealed"
            >
                <svg v-if="isRevealed" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                    <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                    <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                    <path d="m2 2 20 20" />
                </svg>
                <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
            </button>
        </div>
    </div>
</template>
