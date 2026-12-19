import { t } from '@/lib/i18n';
import type { Account, AccountResult, ActionForm, ActionResult, AdminRecord, AuditEntry, Backup, BackupContents, BackupListing, GlobalSearchGroup, FieldDefinition, FieldOption, FieldOptionPage, FileUpload, LibraryItem, LibraryPage, LogEntry, LogFile, PackageUpdate, PaginatedRecords, Place, ResourceDefinition, SecurityReport, SystemInfo, TwoFactorResult, TwoFactorSetup, WidgetDefinition } from '@/types';

export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

const messageForStatus = (status: number, fallback?: string): string => {
    if (status === 401 || status === 419) {
        return t('error_session');
    }

    if (status === 403) {
        return t('error_forbidden');
    }

    if (status === 404) {
        return t('error_missing');
    }

    return fallback ?? t('error_server');
};

/**
 * Upload with XMLHttpRequest, because fetch cannot report upload progress.
 */
function uploadWithProgress<T>(path: string, body: FormData, onProgress?: (fraction: number) => void): Promise<T> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();

        xhr.open('POST', `${window.AdminConfig.apiBase}${path}`);
        xhr.withCredentials = true;
        xhr.responseType = 'json';
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-TOKEN', window.AdminConfig.csrfToken);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) {
                onProgress?.(event.loaded / event.total);
            }
        });

        xhr.addEventListener('error', () => reject(new ApiError(t('error_network'), 0)));
        xhr.addEventListener('load', () => {
            if (xhr.status === 401) {
                window.location.assign(window.AdminConfig.loginUrl);
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(xhr.response as T);

                return;
            }

            const message = xhr.status === 422 ? xhr.response?.message : messageForStatus(xhr.status);

            reject(new ApiError(message ?? messageForStatus(xhr.status), xhr.status, xhr.response?.errors ?? {}));
        });

        xhr.send(body);
    });
}

/**
 * Send a request to the admin API, and throw an ApiError for any failed response.
 */
async function send(path: string, init: RequestInit = {}): Promise<Response> {
    let response: Response;

    try {
        response = await fetch(`${window.AdminConfig.apiBase}${path}`, {
            ...init,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                ...(init.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
                'X-CSRF-TOKEN': window.AdminConfig.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
    } catch {
        throw new ApiError(t('error_network'), 0);
    }

    if (response.status === 401) {
        window.location.assign(window.AdminConfig.loginUrl);
    }

    if (!response.ok) {
        const body = await response.json().catch(() => null);
        const message = response.status === 422 ? body?.message : messageForStatus(response.status);

        throw new ApiError(message ?? messageForStatus(response.status), response.status, body?.errors ?? {});
    }

    return response;
}

/** Also public, as window.Admin.request(). */
export async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
    const response = await send(path, init);

    if (response.status === 204) {
        return undefined as T;
    }

    return (await response.json().catch(() => null)) as T;
}

/**
 * Read an action's answer: its JSON result, or a file, which is saved and reported as a download.
 */
async function actionResult(response: Response): Promise<ActionResult> {
    if (response.headers.get('Content-Type')?.includes('application/json')) {
        return ((await response.json()) as { data: ActionResult }).data;
    }

    const name = downloadName(response.headers.get('Content-Disposition'));

    saveFile(await response.blob(), name);

    return { type: 'download', message: t('action_downloaded', { file: name }), url: null };
}

/**
 * Read the file name from a Content-Disposition header, preferring the encoded filename* form.
 */
function downloadName(header: string | null): string {
    const encoded = header?.match(/filename\*=(?:UTF-8'')?([^;]+)/i)?.[1];

    if (encoded) {
        try {
            return decodeURIComponent(encoded.trim().replace(/^"|"$/g, ''));
        } catch {
            // Fall through to the plain name.
        }
    }

    return header?.match(/filename="?([^";]+)"?/i)?.[1]?.trim() || 'download';
}

/**
 * Hand a file to the browser to save, with no page change.
 */
function saveFile(blob: Blob, name: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = name;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

const fieldPath = (uriKey: string, attribute: string): string => `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}`;

const libraryPath = (uriKey: string, attribute: string, action = ''): string =>
    `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/library${action ? `/${action}` : ''}`;

const withRecord = (values: Record<string, unknown>, recordId?: string | number | null): Record<string, unknown> =>
    recordId === undefined || recordId === null ? values : { ...values, record: String(recordId) };

const recordsPath = (uriKey: string): string => `/resources/${encodeURIComponent(uriKey)}/records`;
const recordPath = (uriKey: string, id: string | number): string => `${recordsPath(uriKey)}/${encodeURIComponent(id)}`;

export const api = {
    /** Return to the super admin who logged in as this admin, and get the page to reload to. */
    async leaveImpersonation(): Promise<string> {
        return (await request<{ data: { redirect: string } }>('/impersonation', { method: 'DELETE' })).data.redirect;
    },

    systemInfo(): Promise<SystemInfo> {
        return request<SystemInfo>('/system-info');
    },

    async securityReport(): Promise<SecurityReport> {
        return (await request<{ data: SecurityReport }>('/system-info/security')).data;
    },

    async packageUpdates(): Promise<PackageUpdate[]> {
        return (await request<{ data: PackageUpdate[] }>('/system-info/updates')).data;
    },

    async account(): Promise<Account> {
        return (await request<{ data: Account }>('/account')).data;
    },

    updateAccount(values: { name: string; email: string; current_password: string }): Promise<AccountResult> {
        return request<AccountResult>('/account', { method: 'PUT', body: JSON.stringify(values) });
    },

    updatePassword(values: { current_password: string; password: string; password_confirmation: string }): Promise<AccountResult> {
        return request<AccountResult>('/account/password', { method: 'PUT', body: JSON.stringify(values) });
    },

    logoutOtherBrowsers(currentPassword: string): Promise<AccountResult> {
        return request<AccountResult>('/account/other-browsers/logout', { method: 'POST', body: JSON.stringify({ current_password: currentPassword }) });
    },

    startTwoFactor(currentPassword: string): Promise<{ data: TwoFactorSetup; message?: string }> {
        return request<{ data: TwoFactorSetup; message?: string }>('/account/two-factor', { method: 'POST', body: JSON.stringify({ current_password: currentPassword }) });
    },

    resendTwoFactorCode(): Promise<{ message: string }> {
        return request<{ message: string }>('/account/two-factor/resend', { method: 'POST' });
    },

    confirmTwoFactor(code: string): Promise<TwoFactorResult> {
        return request<TwoFactorResult>('/account/two-factor/confirm', { method: 'POST', body: JSON.stringify({ code }) });
    },

    newRecoveryCodes(currentPassword: string): Promise<TwoFactorResult> {
        return request<TwoFactorResult>('/account/two-factor/recovery-codes', { method: 'POST', body: JSON.stringify({ current_password: currentPassword }) });
    },

    disableTwoFactor(currentPassword: string): Promise<TwoFactorResult> {
        return request<TwoFactorResult>('/account/two-factor', { method: 'DELETE', body: JSON.stringify({ current_password: currentPassword }) });
    },

    deleteAccount(currentPassword: string): Promise<AccountResult> {
        return request<AccountResult>('/account', { method: 'DELETE', body: JSON.stringify({ current_password: currentPassword }) });
    },

    async resources(): Promise<ResourceDefinition[]> {
        return (await request<{ data: ResourceDefinition[] }>('/resources')).data;
    },

    async dashboard(): Promise<WidgetDefinition[]> {
        return (await request<{ data: { widgets: WidgetDefinition[] } }>('/dashboard')).data.widgets;
    },

    async widgetData(key: string, params: Record<string, string>): Promise<Record<string, unknown>> {
        const query = new URLSearchParams(params).toString();

        return (await request<{ data: Record<string, unknown> }>(`/dashboard/widgets/${encodeURIComponent(key)}${query ? `?${query}` : ''}`)).data;
    },

    records(uriKey: string, query: URLSearchParams): Promise<PaginatedRecords> {
        return request<PaginatedRecords>(`${recordsPath(uriKey)}?${query}`);
    },

    /**
     * One page of a record's related records for a HasMany field, in the related resource's list shape.
     */
    relatedRecords(uriKey: string, id: string | number, attribute: string, query: URLSearchParams): Promise<PaginatedRecords> {
        return request<PaginatedRecords>(`${recordPath(uriKey, id)}/related/${encodeURIComponent(attribute)}?${query}`);
    },

    /**
     * The related record of a HasOne field, in the related resource's detail shape, or null.
     * `exists` is true when the parent has one, even one this admin cannot see.
     */
    async relatedRecord(uriKey: string, id: string | number, attribute: string): Promise<{ record: AdminRecord | null; exists: boolean }> {
        const response = await request<{ data: AdminRecord | null; meta: { exists: boolean } }>(`${recordPath(uriKey, id)}/related/${encodeURIComponent(attribute)}/record`);

        return { record: response.data, exists: response.meta.exists };
    },

    /**
     * One page of the related records a HasMany field could add, as relationship options.
     */
    async attachableRecords(uriKey: string, id: string | number, attribute: string, search: string, page: number): Promise<FieldOptionPage> {
        const query = new URLSearchParams({ page: String(page), ...(search ? { search } : {}) });
        const response = await request<{ data: FieldOption[]; meta: { has_more: boolean } }>(
            `${recordPath(uriKey, id)}/related/${encodeURIComponent(attribute)}/attachable?${query}`,
        );

        return { options: response.data, hasMore: response.meta.has_more };
    },

    attachRecord(uriKey: string, id: string | number, attribute: string, key: string | number): Promise<void> {
        return request<void>(`${recordPath(uriKey, id)}/related/${encodeURIComponent(attribute)}/attach`, { method: 'POST', body: JSON.stringify({ key }) });
    },

    detachRecord(uriKey: string, id: string | number, attribute: string, key: string | number): Promise<void> {
        return request<void>(`${recordPath(uriKey, id)}/related/${encodeURIComponent(attribute)}/${encodeURIComponent(key)}`, { method: 'DELETE' });
    },

    /**
     * One page of a relationship field's options. `params` adds query values, such as `type` for a MorphTo field.
     */
    async fieldOptionPage(uriKey: string, attribute: string, search: string, page: number, params: Record<string, string> = {}): Promise<FieldOptionPage> {
        return api.optionPage(`/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/options`, search, page, params);
    },

    /**
     * One page of a relationship field's options, from `meta.options_path` when the field has one, as in an action's form.
     */
    async relationOptionPage(field: FieldDefinition, uriKey: string, search: string, page: number, params: Record<string, string> = {}): Promise<FieldOptionPage> {
        const path = field.meta.options_path;

        return typeof path === 'string' ? api.optionPage(path, search, page, params) : api.fieldOptionPage(uriKey, field.attribute, search, page, params);
    },

    /**
     * One page of options from a path below the API, which may carry its own query, such as a bulk action's selected `ids`.
     */
    async optionPage(path: string, search: string, page: number, params: Record<string, string> = {}): Promise<FieldOptionPage> {
        const query = new URLSearchParams({ ...params, page: String(page), ...(search ? { search } : {}) });
        const response = await request<{ data: FieldOption[]; meta: { has_more: boolean } }>(`${path}${path.includes('?') ? '&' : '?'}${query}`);

        return { options: response.data, hasMore: response.meta.has_more };
    },

    /**
     * One page of the records a relationship filter can choose from.
     */
    async filterOptionPage(uriKey: string, filter: string, search: string, page: number): Promise<FieldOptionPage> {
        const query = new URLSearchParams({ page: String(page), ...(search ? { search } : {}) });
        const path = `/resources/${encodeURIComponent(uriKey)}/filters/${encodeURIComponent(filter)}/options?${query}`;
        const response = await request<{ data: FieldOption[]; meta: { has_more: boolean } }>(path);

        return { options: response.data, hasMore: response.meta.has_more };
    },

    /**
     * A field's definition as its `dependsOn()` callbacks change it for these form values. `recordId` is the record being edited.
     */
    async refreshField(uriKey: string, attribute: string, values: Record<string, unknown>, recordId: string | null): Promise<FieldDefinition> {
        const path = `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/refresh`;
        const body = JSON.stringify({ values, ...(recordId !== null ? { record: recordId } : {}) });

        return (await request<{ data: FieldDefinition }>(path, { method: 'POST', body })).data;
    },

    async fieldOptions(uriKey: string, attribute: string, search: string): Promise<FieldOption[]> {
        return (await api.fieldOptionPage(uriKey, attribute, search, 1)).options;
    },

    /**
     * Turn text into a slug on the server, so it matches Str::slug(), and is free when the field is unique.
     */
    async generateSlug(uriKey: string, attribute: string, text: string, recordId?: string | number | null): Promise<string> {
        const query = new URLSearchParams({ text, ...(recordId !== undefined && recordId !== null ? { record: String(recordId) } : {}) });
        const path = `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/slug?${query}`;

        return (await request<{ data: { slug: string } }>(path)).data.slug;
    },

    /**
     * Places matching the text, for the place search of an Address or a Location field.
     */
    async searchPlaces(uriKey: string, attribute: string, text: string, session: string, recordId?: string | number | null): Promise<Place[]> {
        const query = new URLSearchParams(withRecord({ q: text, session }, recordId) as Record<string, string>);

        return (await request<{ data: Place[] }>(`${fieldPath(uriKey, attribute)}/places?${query}`)).data;
    },

    /**
     * The chosen place with its point, for a suggestion that came without one, in the same search session.
     */
    async findPlace(uriKey: string, attribute: string, id: string, session: string, recordId?: string | number | null): Promise<Place> {
        const query = new URLSearchParams(withRecord({ id, session }, recordId) as Record<string, string>);

        return (await request<{ data: Place }>(`${fieldPath(uriKey, attribute)}/places/find?${query}`)).data;
    },

    /**
     * Upload a file for a file field. The form then submits the returned token.
     */
    async uploadFile(uriKey: string, attribute: string, file: File, recordId?: string | number | null): Promise<FileUpload> {
        const body = new FormData();

        body.append('file', file);

        if (recordId !== undefined && recordId !== null) {
            body.append('record', String(recordId));
        }

        const path = `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/uploads`;

        return (await request<{ data: FileUpload }>(path, { method: 'POST', body })).data;
    },

    /**
     * Ask the server to download a file for a media field. The form then submits the returned token, as for an upload.
     */
    async uploadFromUrl(uriKey: string, attribute: string, url: string, recordId?: string | number | null): Promise<FileUpload> {
        const path = `/resources/${encodeURIComponent(uriKey)}/fields/${encodeURIComponent(attribute)}/uploads`;
        const body = JSON.stringify(withRecord({ url }, recordId));

        return (await request<{ data: FileUpload }>(path, { method: 'POST', body })).data;
    },

    async libraryPage(
        uriKey: string,
        attribute: string,
        options: { directory?: string; search?: string; page?: number; recordId?: string | number | null },
    ): Promise<LibraryPage> {
        const query = new URLSearchParams();

        Object.entries(withRecord({ directory: options.directory, search: options.search, page: options.page }, options.recordId)).forEach(
            ([key, value]) => value !== undefined && value !== null && value !== '' && query.set(key, String(value)),
        );

        const response = await request<{
            data: LibraryItem[];
            meta: { root: string; directory: string; has_more: boolean; can_manage: boolean };
        }>(`${libraryPath(uriKey, attribute)}?${query}`);

        return {
            items: response.data,
            root: response.meta.root,
            directory: response.meta.directory,
            hasMore: response.meta.has_more,
            canManage: response.meta.can_manage,
        };
    },

    async uploadToLibrary(
        uriKey: string,
        attribute: string,
        file: File,
        directory: string,
        recordId?: string | number | null,
        onProgress?: (fraction: number) => void,
    ): Promise<LibraryItem> {
        const body = new FormData();

        body.append('file', file);
        body.append('directory', directory);

        if (recordId !== undefined && recordId !== null) {
            body.append('record', String(recordId));
        }

        return (await uploadWithProgress<{ data: LibraryItem }>(libraryPath(uriKey, attribute, 'files'), body, onProgress)).data;
    },

    async createLibraryFolder(uriKey: string, attribute: string, directory: string, name: string, recordId?: string | number | null): Promise<LibraryItem> {
        const body = JSON.stringify(withRecord({ directory, name }, recordId));

        return (await request<{ data: LibraryItem }>(libraryPath(uriKey, attribute, 'folders'), { method: 'POST', body })).data;
    },

    transferLibraryItems(
        uriKey: string,
        attribute: string,
        mode: 'move' | 'copy',
        paths: string[],
        destination: string,
        recordId?: string | number | null,
    ): Promise<void> {
        const body = JSON.stringify(withRecord({ paths, destination }, recordId));

        return request<void>(libraryPath(uriKey, attribute, mode), { method: 'POST', body });
    },

    deleteLibraryItems(uriKey: string, attribute: string, paths: string[], recordId?: string | number | null): Promise<void> {
        const body = JSON.stringify(withRecord({ paths }, recordId));

        return request<void>(libraryPath(uriKey, attribute), { method: 'DELETE', body });
    },

    async record(uriKey: string, id: string | number): Promise<AdminRecord> {
        return (await request<{ data: AdminRecord }>(recordPath(uriKey, id))).data;
    },

    async editableRecord(uriKey: string, id: string | number): Promise<AdminRecord> {
        return (await request<{ data: AdminRecord }>(`${recordPath(uriKey, id)}/edit`)).data;
    },

    /** The HTML of a Blade view from Resource::views(), and the record's title. */
    async screenView(uriKey: string, id: string | null, screen: string, query: string): Promise<{ html: string; title: string | null }> {
        const path = id === null ? `/resources/${encodeURIComponent(uriKey)}` : recordPath(uriKey, id);

        return (await request<{ data: { html: string; title: string | null } }>(`${path}/views/${screen}${query ? `?${query}` : ''}`)).data;
    },

    async createRecord(uriKey: string, values: Record<string, unknown>): Promise<AdminRecord> {
        const body = JSON.stringify(values);

        return (await request<{ data: AdminRecord }>(recordsPath(uriKey), { method: 'POST', body })).data;
    },

    async updateRecord(uriKey: string, id: string | number, values: Record<string, unknown>): Promise<AdminRecord> {
        const body = JSON.stringify(values);

        return (await request<{ data: AdminRecord }>(recordPath(uriKey, id), { method: 'PUT', body })).data;
    },

    /**
     * The current value of one inline-editable list column, as the edit form reads it.
     */
    async inlineValue(uriKey: string, id: string | number, attribute: string): Promise<{ value: unknown; label: string | Record<string, string> | null }> {
        return (await request<{ data: { value: unknown; label: string | Record<string, string> | null } }>(`${recordPath(uriKey, id)}/fields/${encodeURIComponent(attribute)}`)).data;
    },

    /**
     * Save one list column. Only that field's rules run, and the record returns in the list shape.
     */
    async updateInline(uriKey: string, id: string | number, attribute: string, value: unknown): Promise<AdminRecord> {
        const body = JSON.stringify({ [attribute]: value });

        return (await request<{ data: AdminRecord }>(`${recordPath(uriKey, id)}/fields/${encodeURIComponent(attribute)}`, { method: 'PATCH', body })).data;
    },

    /**
     * Run a custom action on a record, or a standalone action when id is null.
     *
     * A JSON answer is the action's result. Anything else is a file, which is saved and reported as a download.
     */
    async runAction(uriKey: string, id: string | number | null, key: string, data?: Record<string, unknown>): Promise<ActionResult> {
        const base = id === null ? `/resources/${encodeURIComponent(uriKey)}` : recordPath(uriKey, id);

        return actionResult(await send(`${base}/actions/${encodeURIComponent(key)}`, { method: 'POST', ...(data ? { body: JSON.stringify({ data }) } : {}) }));
    },

    async runBulkAction(uriKey: string, ids: (string | number)[], key: string, data?: Record<string, unknown>): Promise<ActionResult> {
        const path = `/resources/${encodeURIComponent(uriKey)}/bulk-actions/${encodeURIComponent(key)}`;

        return actionResult(await send(path, { method: 'POST', body: JSON.stringify({ ids, ...(data ? { data } : {}) }) }));
    },

    /**
     * Render Markdown as a saved value will be shown. Null for nothing to show.
     */
    async previewMarkdown(markdown: string, images: boolean): Promise<string | null> {
        return (await request<{ data: { html: string | null } }>('/markdown', { method: 'POST', body: JSON.stringify({ markdown, images }) })).data.html;
    },

    /**
     * Get the dialog of an action with fields. A bulk action sends the selected keys, as when it runs.
     */
    async actionForm(uriKey: string, id: string | number | null, ids: (string | number)[] | null, key: string): Promise<ActionForm> {
        const resourceBase = `/resources/${encodeURIComponent(uriKey)}`;

        if (ids !== null) {
            return (await request<{ data: ActionForm }>(`${resourceBase}/bulk-actions/${encodeURIComponent(key)}/form`, { method: 'POST', body: JSON.stringify({ ids }) })).data;
        }

        return (await request<{ data: ActionForm }>(`${id === null ? resourceBase : recordPath(uriKey, id)}/actions/${encodeURIComponent(key)}/form`)).data;
    },

    /**
     * Where a relationship field of an action's form loads its options, with the same record or selected records as the form.
     */
    actionOptionsPath(uriKey: string, id: string | number | null, ids: (string | number)[] | null, key: string, attribute: string): string {
        const fieldPath = `/fields/${encodeURIComponent(attribute)}/options`;

        if (ids !== null) {
            const query = new URLSearchParams(ids.map((selected) => ['ids[]', String(selected)]));

            return `/resources/${encodeURIComponent(uriKey)}/bulk-actions/${encodeURIComponent(key)}${fieldPath}?${query}`;
        }

        return `${id === null ? `/resources/${encodeURIComponent(uriKey)}` : recordPath(uriKey, id)}/actions/${encodeURIComponent(key)}${fieldPath}`;
    },

    /**
     * Search every resource with Resource::globalSearch(), grouped by resource.
     */
    async globalSearch(term: string): Promise<GlobalSearchGroup[]> {
        return (await request<{ data: GlobalSearchGroup[] }>(`/search?${new URLSearchParams({ q: term })}`)).data;
    },

    /**
     * One page of a record's history, newest first.
     */
    async auditHistory(uriKey: string, id: string | number, page: number): Promise<{ entries: AuditEntry[]; hasMore: boolean }> {
        const response = await request<{ data: AuditEntry[]; meta: { has_more: boolean } }>(`${recordPath(uriKey, id)}/audit?page=${page}`);

        return { entries: response.data, hasMore: response.meta.has_more };
    },

    /**
     * The create form's starting values for a copy of a record.
     */
    async duplicateValues(uriKey: string, id: string | number): Promise<{ id: string | number; title: string; fields: Record<string, unknown>; labels: Record<string, string | Record<string, string>> }> {
        return (await request<{ data: { id: string | number; title: string; fields: Record<string, unknown>; labels: Record<string, string | Record<string, string>> } }>(`${recordPath(uriKey, id)}/duplicate`)).data;
    },

    /**
     * Make a copy with the resource's own handler. Returns the copy and the message to show.
     */
    async duplicateRecord(uriKey: string, id: string | number): Promise<{ data: AdminRecord; message: string }> {
        return request<{ data: AdminRecord; message: string }>(`${recordPath(uriKey, id)}/duplicate`, { method: 'POST' });
    },

    /**
     * Download the list as a file, with the list's query plus format and scope. Returns the saved file's name.
     */
    async exportRecords(uriKey: string, query: URLSearchParams): Promise<string> {
        const response = await send(`/resources/${encodeURIComponent(uriKey)}/export?${query}`);
        const name = downloadName(response.headers.get('Content-Disposition'));

        saveFile(await response.blob(), name);

        return name;
    },

    deleteRecord(uriKey: string, id: string | number): Promise<void> {
        return request<void>(recordPath(uriKey, id), { method: 'DELETE' });
    },

    async restoreRecord(uriKey: string, id: string | number): Promise<{ record: AdminRecord; message: string }> {
        const response = await request<{ data: AdminRecord; message: string }>(`${recordPath(uriKey, id)}/restore`, { method: 'POST' });

        return { record: response.data, message: response.message };
    },

    /** Permanently delete every record in the resource's recycle bin that the admin may delete. */
    emptyRecycleBin(uriKey: string): Promise<{ data: { deleted: number; kept: number }; message: string }> {
        return request<{ data: { deleted: number; kept: number }; message: string }>(`/resources/${encodeURIComponent(uriKey)}/trash`, { method: 'DELETE' });
    },

    /**
     * Save the order of a list page's rows: their keys, in their new order.
     */
    reorderRecords(uriKey: string, ids: (string | number)[]): Promise<void> {
        return request<void>(`/resources/${encodeURIComponent(uriKey)}/reorder`, { method: 'POST', body: JSON.stringify({ ids }) });
    },

    /**
     * Move one record of a nested resource under a parent, or to the top level for null, after or before one of its new siblings.
     * Without a sibling it goes last under the parent.
     */
    moveRecord(uriKey: string, move: { id: string | number; parent: string | number | null; after?: string | number; before?: string | number }): Promise<void> {
        return request<void>(`/resources/${encodeURIComponent(uriKey)}/move`, { method: 'POST', body: JSON.stringify(move) });
    },

    forceDeleteRecord(uriKey: string, id: string | number): Promise<void> {
        return request<void>(`${recordPath(uriKey, id)}/force`, { method: 'DELETE' });
    },

    logFiles(): Promise<{ data: LogFile[]; abilities: { delete: boolean } }> {
        return request<{ data: LogFile[]; abilities: { delete: boolean } }>('/logs');
    },

    /** A page of a log file's entries, newest first. Pass the previous page's `next` to read older entries. */
    logEntries(file: string, before: number | null = null): Promise<{ data: LogEntry[]; next: number | null }> {
        const query = before === null ? '' : `?before=${before}`;

        return request<{ data: LogEntry[]; next: number | null }>(`/logs/${encodeURIComponent(file)}${query}`);
    },

    /** Download a log file. Returns the saved file's name. */
    async downloadLogFile(file: string): Promise<string> {
        const response = await send(`/logs/${encodeURIComponent(file)}/download`);
        const name = downloadName(response.headers.get('Content-Disposition'));

        saveFile(await response.blob(), name);

        return name;
    },

    deleteLogFile(file: string): Promise<void> {
        return request<void>(`/logs/${encodeURIComponent(file)}`, { method: 'DELETE' });
    },

    backups(): Promise<BackupListing> {
        return request<BackupListing>('/backups');
    },

    /** Start a backup on the queue. 409 while another one is running. */
    createBackup(contents: BackupContents): Promise<{ running: BackupListing['running'] }> {
        return request<{ running: BackupListing['running'] }>('/backups', { method: 'POST', body: JSON.stringify({ contents }) });
    },

    /** Download a backup. Returns the saved file's name. */
    async downloadBackup(backup: Backup): Promise<string> {
        const response = await send(`/backups/${encodeURIComponent(backup.disk)}/${encodeURIComponent(backup.name)}/download`);
        const name = downloadName(response.headers.get('Content-Disposition'));

        saveFile(await response.blob(), name);

        return name;
    },

    deleteBackup(backup: Backup): Promise<void> {
        return request<void>(`/backups/${encodeURIComponent(backup.disk)}/${encodeURIComponent(backup.name)}`, { method: 'DELETE' });
    },
};
