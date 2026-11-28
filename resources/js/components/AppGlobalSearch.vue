<script setup lang="ts">
import { ArrowDown, ArrowRight, ArrowUp, CornerDownLeft, LoaderCircle, Search, SearchX, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { resources } from '@/lib/state';
import type { GlobalSearchGroup } from '@/types';

/**
 * The topbar's search across every resource with Resource::globalSearch().
 *
 * A button opens a dialog, as does Ctrl+K or Cmd+K anywhere in the admin. The
 * input is a combobox: arrows move through the results, Enter opens one, and
 * Escape closes the dialog. Nothing shows when no resource is in the search.
 */
const MIN_LENGTH = 2;

interface SearchItem {
    id: string;
    label: string;
    subtitle: string | null;
    icon: string;
    to: RouteLocationRaw;
    isMore: boolean;
}

interface TextPart {
    text: string;
    isMatch: boolean;
}

const router = useRouter();
const baseId = useId();
const isOpen = ref(false);
const term = ref('');
const groups = ref<GlobalSearchGroup[]>([]);
const isLoading = ref(false);
const loadError = ref<string | null>(null);
const activeIndex = ref(-1);
const searchedTerm = ref('');
const input = ref<HTMLInputElement>();
const trigger = ref<HTMLButtonElement>();

let searchTimer: number | undefined;
let latestRequest = 0;

const isAvailable = computed(() => resources.value.some((resource) => resource.global_search === true));
const isMac = /Mac|iPhone|iPad/.test(navigator.platform);
const shortcut = isMac ? '⌘K' : 'Ctrl K';

/** Every result, then each group's "see all" link, in the order they show, for keyboard movement. */
const groupItems = computed(() =>
    groups.value.map((group) => ({
        group,
        items: [
            ...group.results.map<SearchItem>((result) => ({
                id: `${baseId}-${group.resource}-${result.id}`,
                label: result.title,
                subtitle: result.subtitle,
                icon: group.icon,
                to: { name: result.view ? 'records.show' : 'records.edit', params: { resource: group.resource, id: result.id } },
                isMore: false,
            })),
            ...(group.has_more
                ? [{ id: `${baseId}-${group.resource}-more`, label: t('global_search_see_all', { name: group.label.toLowerCase() }), subtitle: null, icon: group.icon, to: { name: 'records.index', params: { resource: group.resource }, query: { search: searchedTerm.value } }, isMore: true }]
                : []),
        ],
    })),
);
const items = computed(() => groupItems.value.flatMap((entry) => entry.items));
const activeId = computed(() => items.value[activeIndex.value]?.id);
const showsEmpty = computed(() => !isLoading.value && loadError.value === null && searchedTerm.value.length >= MIN_LENGTH && groups.value.length === 0);

/**
 * Splits a title around each case-insensitive match of the searched term, so matches can be highlighted without v-html.
 */
function highlight(text: string): TextPart[] {
    const needle = searchedTerm.value.toLowerCase();

    if (needle === '') {
        return [{ text, isMatch: false }];
    }

    const parts: TextPart[] = [];
    const haystack = text.toLowerCase();
    let start = 0;
    let found = haystack.indexOf(needle);

    while (found !== -1) {
        if (found > start) {
            parts.push({ text: text.slice(start, found), isMatch: false });
        }

        parts.push({ text: text.slice(found, found + needle.length), isMatch: true });
        start = found + needle.length;
        found = haystack.indexOf(needle, start);
    }

    if (start < text.length) {
        parts.push({ text: text.slice(start), isMatch: false });
    }

    return parts;
}

async function search(searchTerm: string): Promise<void> {
    const requestNumber = ++latestRequest;

    if (searchTerm.trim().length < MIN_LENGTH) {
        groups.value = [];
        searchedTerm.value = '';
        isLoading.value = false;

        return;
    }

    isLoading.value = true;

    try {
        const result = await api.globalSearch(searchTerm.trim());

        if (requestNumber === latestRequest) {
            groups.value = result;
            searchedTerm.value = searchTerm.trim();
            loadError.value = null;
            activeIndex.value = result.length > 0 ? 0 : -1;
        }
    } catch (error) {
        if (requestNumber === latestRequest) {
            loadError.value = (error as ApiError).message;
            groups.value = [];
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

function onInput(): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => search(term.value), 250);
}

async function open(): Promise<void> {
    if (!isAvailable.value) {
        return;
    }

    isOpen.value = true;
    await nextTick();
    input.value?.focus();
    input.value?.select();
}

function close(returnFocus = true): void {
    isOpen.value = false;
    window.clearTimeout(searchTimer);

    if (returnFocus) {
        trigger.value?.focus();
    }
}

function go(item: SearchItem | undefined): void {
    if (!item) {
        return;
    }

    close(false);
    void router.push(item.to);
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        close();
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();

        if (items.value.length > 0) {
            const step = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex.value = (activeIndex.value + step + items.value.length) % items.value.length;
        }
    } else if (event.key === 'Enter') {
        event.preventDefault();
        go(items.value[activeIndex.value]);
    } else if (event.key === 'Tab') {
        // The dialog holds only the input, so Tab would leave it behind the backdrop.
        event.preventDefault();
    }
}

/** Ctrl+K or Cmd+K opens the search from anywhere, as in many apps. */
function onShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();

        if (isOpen.value) {
            input.value?.focus();
        } else {
            void open();
        }
    }
}

watch(activeId, async (id) => {
    if (id) {
        await nextTick();
        document.getElementById(id)?.scrollIntoView({ block: 'nearest' });
    }
});

/** A page behind the dialog must not scroll while it is open. */
watch(isOpen, (value) => document.documentElement.classList.toggle('overflow-hidden', value));

onMounted(() => document.addEventListener('keydown', onShortcut));

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onShortcut);
    document.documentElement.classList.remove('overflow-hidden');
    window.clearTimeout(searchTimer);
});
</script>

<template>
    <div v-if="isAvailable" class="contents">
        <button
            ref="trigger"
            type="button"
            class="flex size-[2.375rem] flex-none cursor-pointer items-center justify-center gap-2 rounded-md border border-line bg-surface text-sm text-muted shadow-control transition-colors hover:bg-raised hover:text-ink sm:h-auto sm:w-64 sm:justify-start sm:border-0 sm:bg-canvas sm:px-3 sm:hover:bg-line-soft sm:shadow-none sm:py-2 lg:w-96"
            :aria-label="t('global_search')"
            :aria-keyshortcuts="isMac ? 'Meta+K' : 'Control+K'"
            data-global-search
            @click="open"
        >
            <Search class="size-5 flex-none sm:size-4" aria-hidden="true" />
            <span class="hidden flex-1 text-left sm:inline">{{ t('global_search_placeholder') }}</span>
            <kbd class="hidden rounded border border-line bg-raised px-1.5 font-sans text-xs leading-4 text-muted sm:inline" aria-hidden="true">{{ shortcut }}</kbd>
        </button>

        <Teleport to="body">
            <Transition enter-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-100 ease-in motion-reduce:transition-none" leave-to-class="opacity-0">
                <div v-if="isOpen" class="fixed inset-0 z-50 flex items-start justify-center bg-black/50 px-4 pt-[12vh] backdrop-blur-sm" @pointerdown.self="close()">
                    <div
                        role="dialog"
                        aria-modal="true"
                        :aria-label="t('global_search')"
                        class="admin-pop-in flex max-h-[70vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-surface text-sm text-ink shadow-2xl shadow-black/20"
                        data-global-search-dialog
                    >
                        <div class="flex items-center gap-3 border-b border-line px-5">
                            <LoaderCircle v-if="isLoading" class="size-5 flex-none animate-spin text-accent motion-reduce:animate-none" aria-hidden="true" />
                            <Search v-else class="size-5 flex-none text-muted" aria-hidden="true" />
                            <input
                                ref="input"
                                v-model="term"
                                type="search"
                                role="combobox"
                                autocomplete="off"
                                spellcheck="false"
                                :aria-expanded="items.length > 0"
                                :aria-controls="`${baseId}-results`"
                                :aria-activedescendant="activeId"
                                aria-autocomplete="list"
                                :aria-label="t('global_search')"
                                :placeholder="t('global_search_placeholder')"
                                class="w-full min-w-0 bg-transparent py-4 text-base text-ink placeholder:text-muted focus:outline-none [&::-webkit-search-cancel-button]:hidden"
                                @input="onInput"
                                @keydown="onKeydown"
                            />
                            <button
                                type="button"
                                class="flex flex-none cursor-pointer items-center rounded-md p-1.5 text-muted transition-colors hover:bg-raised hover:text-ink sm:border sm:border-line sm:bg-raised sm:px-2 sm:py-1 sm:text-xs sm:font-medium"
                                :aria-label="t('close')"
                                @click="close()"
                            >
                                <X class="size-4 sm:hidden" aria-hidden="true" />
                                <span class="hidden sm:inline" aria-hidden="true">{{ t('global_search_key_escape') }}</span>
                            </button>
                        </div>

                        <div :id="`${baseId}-results`" role="listbox" :aria-label="t('global_search_results')" class="min-h-0 overflow-y-auto p-2">
                            <div v-for="entry in groupItems" :key="entry.group.resource" role="group" :aria-labelledby="`${baseId}-${entry.group.resource}-heading`" class="mb-1 last:mb-0">
                                <p :id="`${baseId}-${entry.group.resource}-heading`" class="px-3 pt-2 pb-1.5 text-xs font-semibold text-muted">
                                    {{ entry.group.label }}
                                </p>
                                <div
                                    v-for="item in entry.items"
                                    :id="item.id"
                                    :key="item.id"
                                    role="option"
                                    :aria-selected="item.id === activeId"
                                    class="flex cursor-pointer items-center gap-3 rounded-xl px-3 py-2 transition-colors"
                                    :class="item.id === activeId ? 'bg-accent-soft' : 'hover:bg-raised'"
                                    @pointermove="activeIndex = items.indexOf(item)"
                                    @click="go(item)"
                                >
                                    <span
                                        class="flex size-9 flex-none items-center justify-center rounded-lg border transition-colors"
                                        :class="item.id === activeId ? 'border-transparent bg-accent text-accent-ink' : 'border-line bg-surface text-muted'"
                                        aria-hidden="true"
                                    >
                                        <ArrowRight v-if="item.isMore" class="size-4" />
                                        <component :is="icon(item.icon)" v-else class="size-4" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span v-if="item.isMore" class="block truncate font-medium" :class="item.id === activeId ? 'text-accent' : 'text-ink'">{{ item.label }}</span>
                                        <span v-else class="block truncate" :class="item.id === activeId ? 'text-accent' : 'text-ink'">
                                            <template v-for="(part, index) in highlight(item.label)" :key="index">
                                                <mark v-if="part.isMatch" class="rounded-sm font-semibold text-accent" :class="item.id === activeId ? 'bg-transparent' : 'bg-accent-soft'">{{ part.text }}</mark>
                                                <template v-else>{{ part.text }}</template>
                                            </template>
                                        </span>
                                        <span v-if="item.subtitle" class="mt-0.5 block truncate text-xs text-muted">{{ item.subtitle }}</span>
                                    </span>
                                    <CornerDownLeft v-if="item.id === activeId" class="size-4 flex-none text-accent" aria-hidden="true" />
                                </div>
                            </div>

                            <p v-if="loadError" role="alert" class="px-3 py-8 text-center text-danger">{{ loadError }}</p>
                            <div v-else-if="showsEmpty" class="flex flex-col items-center gap-3 px-3 py-10 text-center text-muted">
                                <span class="flex size-11 items-center justify-center rounded-xl bg-raised" aria-hidden="true"><SearchX class="size-5" /></span>
                                <p>{{ t('global_search_empty', { term: searchedTerm }) }}</p>
                            </div>
                            <div v-else-if="groups.length === 0 && !isLoading" class="flex flex-col items-center gap-3 px-3 py-10 text-center text-muted">
                                <span class="flex size-11 items-center justify-center rounded-xl bg-accent-soft text-accent" aria-hidden="true"><Search class="size-5" /></span>
                                <p>{{ t('global_search_hint', { count: MIN_LENGTH }) }}</p>
                            </div>
                        </div>

                        <div class="hidden items-center gap-4 border-t border-line bg-raised px-5 py-2.5 text-xs text-muted sm:flex" aria-hidden="true">
                            <span class="flex items-center gap-1.5">
                                <kbd class="inline-flex size-5 items-center justify-center rounded border border-line bg-surface shadow-control"><ArrowUp class="size-3" /></kbd>
                                <kbd class="inline-flex size-5 items-center justify-center rounded border border-line bg-surface shadow-control"><ArrowDown class="size-3" /></kbd>
                                {{ t('global_search_key_move') }}
                            </span>
                            <span class="flex items-center gap-1.5">
                                <kbd class="inline-flex size-5 items-center justify-center rounded border border-line bg-surface shadow-control"><CornerDownLeft class="size-3" /></kbd>
                                {{ t('global_search_key_open') }}
                            </span>
                            <span class="flex items-center gap-1.5">
                                <kbd class="inline-flex h-5 items-center rounded border border-line bg-surface px-1.5 font-sans shadow-control">{{ t('global_search_key_escape') }}</kbd>
                                {{ t('global_search_key_close') }}
                            </span>
                        </div>

                        <p class="sr-only" role="status" aria-live="polite">{{ isLoading ? t('global_search_searching') : searchedTerm ? t('global_search_count', { count: items.filter((item) => !item.isMore).length }) : '' }}</p>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
