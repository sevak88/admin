import { computed, type ComputedRef, ref } from 'vue';
import { api } from '@/lib/api';
import type { ResourceDefinition } from '@/types';

export const resources = ref<ResourceDefinition[]>([]);
export const resourcesError = ref<string | null>(null);
export const notice = ref<string | null>(null);
/** Whether the notice reports a success or a failure, which changes its icon. */
export const noticeTone = ref<'success' | 'error'>('success');
export const currentRecordTitle = ref<string | null>(null);
/** The logged-in admin's name, updated when they save their account. */
export const userName = ref<string | null>(window.AdminConfig.userName);

let noticeTimer: number | undefined;

export async function loadResources(): Promise<void> {
    try {
        resources.value = await api.resources();
    } catch (error) {
        resourcesError.value = (error as Error).message;
    }
}

export function showNotice(message: string, tone: 'success' | 'error' = 'success'): void {
    notice.value = message;
    noticeTone.value = tone;

    window.clearTimeout(noticeTimer);
    noticeTimer = window.setTimeout(() => {
        notice.value = null;
    }, 4000);
}

export function useResource(uriKey: () => string): ComputedRef<ResourceDefinition | undefined> {
    return computed(() => resources.value.find((resource) => resource.uri_key === uriKey()));
}
