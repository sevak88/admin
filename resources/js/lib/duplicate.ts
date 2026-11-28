import { ref, type ComputedRef } from 'vue';
import { useRouter } from 'vue-router';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { showNotice } from '@/lib/state';
import type { ResourceDefinition } from '@/types';

interface DuplicatedRecord {
    id: string | number;
    title: string;
}

/**
 * Duplicate a record the way the resource says: open the create form filled with its values,
 * or run the resource's handler on the server, after its confirmation, and open the copy.
 */
export function useDuplicate(resource: ComputedRef<ResourceDefinition | undefined>) {
    const router = useRouter();
    /** The record waiting for the handler's confirmation. */
    const pendingRecord = ref<DuplicatedRecord | null>(null);
    const isDuplicating = ref(false);

    async function run(record: DuplicatedRecord): Promise<void> {
        const uriKey = resource.value?.uri_key;

        if (!uriKey || isDuplicating.value) {
            return;
        }

        isDuplicating.value = true;

        try {
            const { data: copy, message } = await api.duplicateRecord(uriKey, record.id);

            showNotice(message);
            pendingRecord.value = null;

            if (copy.abilities.update) {
                await router.push({ name: 'records.edit', params: { resource: uriKey, id: copy.id } });
            } else if (copy.abilities.view) {
                await router.push({ name: 'records.show', params: { resource: uriKey, id: copy.id } });
            }
        } catch (error) {
            showNotice((error as ApiError).message, 'error');
        } finally {
            isDuplicating.value = false;
        }
    }

    function start(record: DuplicatedRecord): void {
        const definition = resource.value?.duplicate;

        if (!definition || !resource.value) {
            return;
        }

        if (definition.mode === 'form') {
            void router.push({ name: 'records.create', params: { resource: resource.value.uri_key }, query: { duplicate: String(record.id) } });
        } else if (definition.confirm !== null) {
            pendingRecord.value = record;
        } else {
            void run(record);
        }
    }

    function confirm(): void {
        if (pendingRecord.value) {
            void run(pendingRecord.value);
        }
    }

    function cancel(): void {
        pendingRecord.value = null;
    }

    /** The heading of the handler's confirmation dialog. */
    const confirmHeading = (record: DuplicatedRecord | null): string => t('duplicate_confirm_heading', { title: record?.title ?? '' });

    return { pendingRecord, isDuplicating, start, confirm, cancel, confirmHeading };
}
