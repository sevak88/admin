export type FieldMode = 'index' | 'detail' | 'form';

export interface FieldProps {
    field: FieldDefinition;
    mode: FieldMode;
    modelValue: unknown;
    /** Text from `labels`, or a map of key => text for a field holding several keys, such as BelongsToMany. */
    displayValue?: string | Record<string, string>;
    inputId?: string;
    describedBy?: string;
    invalid?: boolean;
    /** Form only: every value on the form, read-only, with translatable values as maps of locale => value. */
    formValues?: Readonly<Record<string, unknown>>;
    /** Form only: the content locale being edited. */
    locale?: string;
    /** Form only: errors below the field's own input, keyed by the rest of the path, such as `0.question` for `faq.0.question`. */
    errors?: Readonly<Record<string, string[]>>;
    /** Form only: the route key of the record being edited, or null on a create form. Fields fall back to the route when it is not passed, as in an inline list editor, which has no record in its route. */
    recordId?: string | null;
}

/** A point on a map, in degrees. */
export interface MapPoint {
    lat: number;
    lng: number;
}

/**
 * The props every map driver component receives, from `window.Admin.map()`. It emits `update:marker` with the point
 * a click or a drag gives, and follows changes of `marker` from outside by moving the marker and the view.
 */
export interface MapProps {
    marker: MapPoint | null;
    /** Where the map starts while there is no marker. */
    center: MapPoint;
    zoom: number;
    /** Whether a click or a drag may move the marker. */
    editable: boolean;
    /** The provider's browser options, from the field's `meta.map`: `driver`, and `tiles`, `attribution`, `max_zoom`, `key` or `map_id`. */
    options: Record<string, unknown>;
    /** The map's accessible name. */
    label: string;
}

/** A place a search found, from `GET .../places`. `lat` and `lng` are null until `places/find` completes it. */
export interface Place {
    id: string;
    label: string;
    lat: number | null;
    lng: number | null;
    parts: Record<string, string | null>;
}

/** The props every rich text editor component receives, and emits `update:modelValue` with HTML or null. */
export interface RichTextEditorProps {
    modelValue: string | null;
    inputId?: string;
    label: string;
    describedBy?: string;
    invalid?: boolean;
    disabled?: boolean;
    /** Offer an image button, from RichText::allowImages(). */
    allowImages?: boolean;
    /** Keep all static HTML, with styles, classes and any element, from RichText::fullHtml(). Editors that cannot keep it may ignore it. */
    fullHtml?: boolean;
    /** Extra attributes the server keeps, by element, from RichText::allowAttributes(). */
    attributes?: Record<string, string[]>;
}

/** What an adapter's mount() receives: the editor props, the element to start in, and a callback for changes. */
export interface RichTextEditorMountOptions extends Omit<RichTextEditorProps, 'modelValue'> {
    /** The starting HTML, or null when empty. */
    value: string | null;
    /** Call with the new HTML, or null when the editor is empty, after every change. */
    onChange: (html: string | null) => void;
}

/** A running editor started by an adapter. */
export interface RichTextEditorInstance {
    /** Replace the content without calling onChange, such as after another record loads. */
    setValue: (html: string | null) => void;
    setDisabled?: (disabled: boolean) => void;
    setInvalid?: (invalid: boolean) => void;
    destroy: () => void;
}

/**
 * Starts any editor, such as a third-party one, inside the element the admin gives it.
 * The admin draws the border and error state around that element.
 */
export interface RichTextEditorAdapter {
    mount: (element: HTMLElement, options: RichTextEditorMountOptions) => RichTextEditorInstance | Promise<RichTextEditorInstance>;
}

export interface FieldOption {
    id: string | number;
    title: string;
}

export interface FieldOptionPage {
    options: FieldOption[];
    hasMore: boolean;
}

export interface StoredFile {
    path: string;
    name: string;
    url: string;
}

export interface StoredMedia {
    id: number | string;
    name: string;
    size: number;
    mime_type: string | null;
    url: string;
    preview_url: string;
}

export interface FileUpload {
    token: string;
    name: string;
    size: number;
}

export interface LibraryItem {
    type: 'directory' | 'file';
    name: string;
    path: string;
    size: number | null;
    last_modified: number | null;
    url: string | null;
    pickable: boolean;
}

export interface LibraryPage {
    items: LibraryItem[];
    root: string;
    directory: string;
    hasMore: boolean;
    canManage: boolean;
}

/** The logged-in admin's own account, from the account API. */
export interface Account {
    name: string;
    email: string;
    /** Whether a changed email must be verified again. */
    email_verification: boolean;
    /** Whether deletion is on and another account exists. */
    can_delete: boolean;
    two_factor: TwoFactorState;
}

export type TwoFactorMethod = 'authenticator' | 'email';

/** The admin's second login step, and the method the config offers for new setups. */
export interface TwoFactorState {
    /** Whether admin.two_factor.enabled is on. Off hides the section. */
    available: boolean;
    method: TwoFactorMethod | null;
    enabled: boolean;
    /** The method the admin confirmed, which they keep if the config changes. */
    enabled_method: TwoFactorMethod | null;
    recovery_codes_left: number;
}

/** A started setup: a QR code and key for an authenticator app, or the address a code was emailed to. */
export interface TwoFactorSetup {
    method: TwoFactorMethod;
    secret?: string;
    uri?: string;
    /** Server-made SVG of the QR code. */
    qr_svg?: string;
    email?: string;
}

/** The answer to turning two-factor on, or to new recovery codes, which are shown once. */
export interface TwoFactorResult {
    data: TwoFactorState;
    recovery_codes?: string[];
    message?: string;
}

/** The answer to an account change: a message to show, and a page to load instead, such as the login page. */
export interface AccountResult {
    data?: Account;
    message?: string;
    redirect?: string | null;
}

export interface AdminConfig {
    appName: string;
    /** The admin.brand logo for the light theme, or null for the package's own logo. */
    logoUrl: string | null;
    /** The admin.brand logo for the dark theme, or null for the package's own logo. */
    darkLogoUrl: string | null;
    /** Whether the account page is on, which links the user's name in the top bar to it. */
    accountEnabled: boolean;
    /** Whether the user may open the dashboard. Without it, the sidebar leaves it out and the home page opens the first resource. */
    dashboard: boolean;
    /** The log files screen, or null when admin.logs is off or the user may not open it. */
    logs: { delete: boolean } | null;
    /** The backups screen, or null when admin.backups is off, spatie/laravel-backup is missing, or the user may not open it. */
    backups?: { create: boolean; delete: boolean } | null;
    /** Whether the top bar has the system information button, which every admin gets while roles are off, and only super admins while they are on. */
    systemInfo?: boolean;
    /** The sidebar's groups, in order. The sidebar leaves out those holding nothing the user may open. */
    navigationGroups?: NavigationGroup[];
    /** Set while a super admin is logged in as this admin, with the super admin's name for the way back, and this admin's email. */
    impersonation: { impersonatorName: string | null; userEmail: string | null } | null;
    basePath: string;
    apiBase: string;
    loginUrl: string;
    logoutUrl: string;
    localeUrl: string;
    locale: string;
    locales: Record<string, string>;
    contentLocales: Record<string, string>;
    contentLocale: string;
    mainContentLocale: string;
    csrfToken: string;
    userName: string | null;
    translations: Record<string, string>;
    /** Versioned URLs of the built-in rich text editors, by name, or null when that asset is missing. */
    editorUrls: Record<string, string | null>;
    /** Versioned URL of admin-charts.js, loaded only when a chart widget shows. */
    chartsUrl: string | null;
    /** Versioned URL of admin-maps.js, loaded only when a map shows. */
    mapsUrl: string | null;
    /** Versioned URL of admin-icons.js, loaded only when an icon field shows. */
    iconsUrl: string | null;
}

/** A sidebar group, from Admin::navigationGroups(), that resources join with Resource::group(). */
export interface NavigationGroup {
    key: string;
    label: string;
    icon: string;
    /** Closed until an admin opens it, unless it holds the current page. */
    collapsed: boolean;
}

/** A group of rows in the system information panel, with labels in the interface language. */
export interface SystemInfoGroup {
    key: string;
    label: string;
    /** `value` is null when the server could not read it. `warning` says why a value needs attention. */
    items: { key: string; label: string; value: string | null; warning: string | null }[];
}

/** A newer release of a package, shown under the row with the same key. */
export interface PackageUpdate {
    key: string;
    /** `update` is within the installed major version and `major` beyond it. `latest` is for development versions, which cannot be compared. */
    status: 'update' | 'major' | 'current' | 'latest' | 'unknown';
    version: string | null;
    /** The release's changes in the documentation's changelog, for this package only. Left out by servers that have none. */
    notes_url?: string | null;
}

/** Known vulnerabilities in the installed Composer packages, the most severe package and advisory first. */
export interface SecurityReport {
    /** `unknown` when it could not be checked, which never means safe. */
    status: 'safe' | 'vulnerable' | 'unknown';
    /** How many packages were checked, and how many were not because they came from elsewhere than Packagist. */
    checked: number;
    skipped: number;
    /** How many advisories there are in all. */
    advisories: number;
    packages: {
        name: string;
        version: string;
        /** Whether only development needs it. */
        dev: boolean;
        advisories: { title: string; severity: 'critical' | 'high' | 'medium' | 'low' | null; cve: string | null; link: string | null }[];
    }[];
}

/** What GET system-info answers, and whether the panel should ask for the slower parts too. */
export interface SystemInfo {
    data: SystemInfoGroup[];
    checks_updates?: boolean;
    checks_security?: boolean;
}

/** A file on the log files screen. */
export interface LogFile {
    name: string;
    size: number;
    modified_at: string;
}

/** What a new backup holds. */
export type BackupContents = 'full' | 'database' | 'files';

/** A backup on the backups screen, found by its disk and file name. */
export interface Backup {
    disk: string;
    name: string;
    size: number;
    date: string;
}

/** The backups screen: every backup newest first, each disk, the run in progress and the last failure. */
export interface BackupListing {
    data: Backup[];
    disks: { name: string; reachable: boolean }[];
    running: { contents: BackupContents; started_by: string; started_at: string } | null;
    failure: { contents: BackupContents; failed_at: string } | null;
    abilities: { create: boolean; delete: boolean };
}

/** One entry of a log file. Text outside Laravel's entry format comes with a null level. */
export interface LogEntry {
    /** Where the entry starts in the file, in bytes, unique within the file. */
    offset: number;
    date: string | null;
    environment: string | null;
    level: string | null;
    /** The entry's first line. */
    message: string;
    /** The lines after it, such as a stack trace. */
    details: string | null;
    /** Whether the message or details were shortened. */
    truncated: boolean;
}

export interface FieldDefinition {
    attribute: string;
    label: string;
    component: string;
    sortable: boolean;
    searchable: boolean;
    readonly: boolean;
    translatable: boolean;
    /** List columns only: whether the cell opens an inline editor. The field with the same attribute in `fields` writes it. */
    inline_editable?: boolean;
    help: string | null;
    default: unknown;
    tab: string | null;
    /** The condition from `showWhen()` or `hideWhen()` that decides whether the field shows, or null when it always does. */
    show_when?: FieldCondition | null;
    /** Attributes of the fields whose values change this field through `dependsOn()`. The form asks for a new definition when one changes. */
    depends_on?: string[];
    visibility: Record<'index' | 'detail' | 'create' | 'update', boolean>;
    /** Whether the field's rules contain `required`, which applies only to the main locale of a translatable field. */
    required: Record<'create' | 'update', boolean>;
    meta: Record<string, unknown>;
}

/**
 * A test on other fields' values, from `WebtopUs\Admin\Fields\Condition`. `lib/conditions.ts` evaluates it.
 */
export type FieldCondition =
    | {
          attribute: string;
          operator: 'equals' | 'not_equals' | 'in' | 'not_in' | 'filled' | 'blank' | 'greater_than' | 'less_than';
          value: string | number | boolean | (string | number | boolean)[] | null;
      }
    | { all: FieldCondition[] }
    | { any: FieldCondition[] }
    | { not: FieldCondition };

export interface ResourceTab {
    key: string;
    label: string;
}

/**
 * A part of the form's layout, from `WebtopUs\Admin\Support\FormLayout`. Fields are named by attribute, and only top nodes have a tab.
 */
export interface ResourceLayoutNode {
    type: 'field' | 'section' | 'columns' | 'heading' | 'note';
    tab?: string | null;
    /** Fields only. */
    attribute?: string;
    /** Sections only: unique in the form. */
    key?: string;
    label?: string;
    description?: string | null;
    collapsible?: boolean;
    collapsed?: boolean;
    columns?: number;
    text?: string;
    tone?: string;
    show_when?: FieldCondition | null;
    items?: ResourceLayoutNode[];
}

/** A resource's screens, as Resource::views() keys them. */
export type ResourceScreenName = 'index' | 'create' | 'show' | 'edit' | 'history';

export interface ResourceDefinition {
    uri_key: string;
    label: string;
    singular_label: string;
    icon: string;
    /** The key of the sidebar group the resource is listed in, or null outside every group. */
    group?: string | null;
    per_page: number;
    /** Page sizes people can choose, in order, including `per_page`. */
    per_page_options: number[];
    searchable: boolean;
    abilities: { view_any: boolean; create: boolean };
    /** Whether deleted records can be shown, restored and deleted permanently, because the model uses SoftDeletes. */
    soft_deletes?: boolean;
    /** Rows can be dragged into order, from Resource::reorder(). */
    reorder?: boolean;
    /** Records nest under each other, from Reorder::nested(), with the levels maxDepth() allows, or null. */
    tree?: { max_depth: number | null } | null;
    fields: FieldDefinition[];
    columns: FieldDefinition[];
    tabs: ResourceTab[];
    /** The form's layout. Without it, fields are listed in order. */
    layout?: ResourceLayoutNode[];
    /** The host's own views by screen. `name` is a Vue view's path, and null for Blade, which the server renders. */
    views?: Partial<Record<ResourceScreenName, { type: 'vue' | 'blade'; name: string | null }>>;
    filters?: FilterDefinition[];
    /** Standalone actions shown at the top of the list. */
    actions?: ActionDefinition[];
    /** Actions for the rows selected on the list. None means the list has no row checkboxes. */
    bulk_actions?: BulkActionDefinition[];
    /** The list's export, from Resource::export(), or null when there is no Export button. */
    export?: ExportDefinition | null;
    /** How records are duplicated, from Resource::duplicate(), or null when they cannot be. */
    duplicate?: DuplicateDefinition | null;
    /** Whether the topbar's search covers this resource. */
    global_search?: boolean;
}

/** One resource's matches in the topbar's search, from Resource::globalSearch(). */
export interface GlobalSearchGroup {
    resource: string;
    label: string;
    icon: string;
    results: { id: string | number; title: string; subtitle: string | null; view: boolean; update: boolean }[];
    /** More records match than the resource shows. */
    has_more: boolean;
}

/** One changed field in an audit entry. A masked change has no values, only the fact that it changed. */
export interface AuditChange {
    label: string;
    masked?: boolean;
    old?: unknown;
    new?: unknown;
    old_label?: string | Record<string, string> | null;
    new_label?: string | Record<string, string> | null;
}

/** One entry of a record's history, from Resource::audit(). */
export interface AuditEntry {
    id: number;
    event: 'created' | 'updated' | 'deleted' | 'restored' | 'force_deleted' | 'action' | 'reordered';
    /** The action's key, for the action event. */
    action: string | null;
    /** The admin's name when the entry was written, or null. */
    user: string | null;
    changes: Record<string, AuditChange>;
    meta: { input?: { label: string; value: string }[]; inline?: string; bulk?: boolean; deleted?: boolean; duplicate_of?: string; impersonator?: { id: string | number; name: string | null } };
    created_at: string | null;
}

export interface DuplicateDefinition {
    /** `form` opens the create form filled with the record's values. `handler` makes the copy on the server. */
    mode: 'form' | 'handler';
    /** The question asked before the handler runs, or null. */
    confirm: string | null;
}

export interface ExportDefinition {
    /** The formats offered, in order, such as csv and xlsx. */
    formats: { key: string; label: string }[];
    /** The most records an export of all matching records may have. */
    max_rows: number;
}

export interface FilterDefinition {
    key: string;
    label: string;
    component: string;
    default: unknown;
    meta: Record<string, unknown>;
}

/**
 * A filter's value as the URL holds it: one string, a list for several choices, or parts such as { from, to }.
 */
export type FilterValue = string | string[] | Record<string, string> | null;

/** The props every filter component receives. */
export interface FilterProps {
    filter: FilterDefinition;
    /** The current value, or null when the filter is off. */
    modelValue: FilterValue;
    /** The URI key of the resource being listed. */
    uriKey: string;
    inputId: string;
    /** The label of the current value, from the list response, such as a related record's title. */
    valueLabel?: string | null;
}

export interface ActiveFilter {
    value: unknown;
    label: string | null;
}

export interface AdminRecord {
    id: string | number;
    title: string;
    fields: Record<string, unknown>;
    labels: Record<string, string | Record<string, string>>;
    /** Attributes of fields that their condition hides for this record. Lists and pages send them with a null value. */
    hidden?: string[];
    abilities: { view: boolean; update: boolean; delete: boolean; restore?: boolean; force_delete?: boolean; duplicate?: boolean; audit?: boolean };
    /** Whether the record is soft deleted. It can then only be read, restored or deleted permanently. */
    trashed?: boolean;
    /** When the record was soft deleted, as ISO 8601, or null. */
    deleted_at?: string | null;
    /** Custom actions offered for this record. Sent on list and detail records, empty on the edit form. */
    actions?: ActionDefinition[];
    /** The record's place in a nested list: its parent's key, null at the top, its depth from 0, and its number of children. */
    tree?: TreePlace;
}

export interface TreePlace {
    parent: string | number | null;
    depth: number;
    children: number;
}

/**
 * A custom action button from Resource::actions(). A link action has a url and never calls the API.
 */
export interface ActionDefinition {
    key: string;
    label: string;
    icon: string | null;
    /** The question asked before the action runs, or null to run at once. */
    confirm: string | null;
    destructive: boolean;
    url: string | null;
    new_tab: boolean;
    /** The action asks for values in a dialog before it runs. */
    form?: boolean;
    /** Runs in the browser instead of calling the API, for menu items the page adds, such as Duplicate. */
    handler?: () => void;
}

/** The dialog of an action with fields, and the values it starts with. */
export interface ActionForm {
    fields: FieldDefinition[];
    layout: ResourceLayoutNode[];
    values: Record<string, unknown>;
    /** Titles of the records relationship fields start with, as in a record's `labels`. */
    labels: Record<string, string | Record<string, string>>;
}

/**
 * A bulk action from Resource::bulkActions(). Its confirmation may contain `:count`, the number selected.
 */
export interface BulkActionDefinition extends ActionDefinition {
    /** The ability every selected row must have, matching a key of the record's `abilities`. */
    ability: 'view' | 'update' | 'delete';
}

/**
 * What the server asks the admin to do after an action ran. A file download never reaches this shape.
 */
export interface ActionResult {
    type: 'message' | 'error' | 'redirect' | 'open' | 'download';
    message: string | null;
    url: string | null;
}

export interface PaginatedRecords {
    data: AdminRecord[];
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    /** The filters applied to this page, including defaults, keyed by filter key. */
    filters?: Record<string, ActiveFilter>;
    /** Whether the page is a nested resource's tree: its top level records, each followed by everything under it. */
    tree?: boolean;
}

export interface WidgetDefinition {
    key: string;
    label: string;
    component: string;
    /** A share of the dashboard's row: 1/4, 1/3, 1/2, 2/3, 3/4 or full. */
    width: string;
    help: string | null;
    icon: string | null;
    refresh_seconds: number | null;
    /** False for widgets drawn only from meta, such as text, which make no data request. */
    has_data: boolean;
    meta: Record<string, unknown>;
}

/** The props every widget component receives. */
export interface WidgetProps {
    widget: WidgetDefinition;
    /** The data from the widget's endpoint, or null before the first load. */
    data: Record<string, unknown> | null;
    loading: boolean;
    error: string | null;
    /** The viewer's choices sent with each data request, such as { range: '7d' }. */
    params: Record<string, string>;
}

declare global {
    interface Window {
        AdminConfig: AdminConfig;
        /** Set by dist/admin-charts.js. Internal, not part of the plugin API. */
        AdminChartCanvas?: import('vue').Component;
        AdminIcons?: Record<string, [tag: string, attributes: Record<string, string>][]>;
        AdminTheme: { current: () => 'light' | 'dark'; toggle: () => 'light' | 'dark' };
        Admin: {
            AppActions: import('vue').Component;
            AppButton: import('vue').Component;
            AppChart: import('vue').Component;
            AppCheckbox: import('vue').Component;
            AppDatePicker: import('vue').Component;
            AppExport: import('vue').Component;
            AppGlobalSearch: import('vue').Component;
            AppFieldValue: import('vue').Component;
            AppFileManager: import('vue').Component;
            AppPasswordInput: import('vue').Component;
            AppPopoverLayer: import('vue').Component;
            AppSelect: import('vue').Component;
            AppSlot: import('vue').Component;
            AppSystemInfo: import('vue').Component;
            AppWidgetGrid: import('vue').Component;
            editor: (name: string, editor: import('vue').Component | RichTextEditorAdapter) => void;
            field: (name: string, component: import('vue').Component) => void;
            map: (name: string, component: import('vue').Component) => void;
            fieldOptionPage: (uriKey: string, attribute: string, search: string, page: number, params?: Record<string, string>) => Promise<FieldOptionPage>;
            fieldOptions: (uriKey: string, attribute: string, search: string) => Promise<FieldOption[]>;
            filter: (name: string, component: import('vue').Component) => void;
            filterOptionPage: (uriKey: string, filter: string, search: string, page: number) => Promise<FieldOptionPage>;
            formatNumber: (value: number, options?: import('@/lib/numbers').NumberFormat) => string;
            generateSlug: (uriKey: string, attribute: string, text: string, recordId?: string | number | null) => Promise<string>;
            icon: (name: string) => import('vue').Component;
            inputClasses: string;
            LocaleSwitcher: import('vue').Component;
            notify: (message: string, tone?: 'success' | 'error') => void;
            part: (name: string, component: import('vue').Component) => void;
            relationOptionPage: (field: FieldDefinition, uriKey: string, search: string, page: number, params?: Record<string, string>) => Promise<FieldOptionPage>;
            request: <T>(path: string, init?: RequestInit) => Promise<T>;
            RouterLink: typeof import('vue-router').RouterLink;
            slot: (name: string, component: import('vue').Component) => void;
            uploadFile: (uriKey: string, attribute: string, file: File, recordId?: string | number | null) => Promise<FileUpload>;
            t: (key: string, replacements?: Record<string, string | number | null>) => string;
            useRoute: typeof import('vue-router').useRoute;
            useRouter: typeof import('vue-router').useRouter;
            view: (path: string, component: import('vue').Component) => void;
            Vue: typeof import('vue');
            widget: (name: string, component: import('vue').Component) => void;
        };
    }
}
