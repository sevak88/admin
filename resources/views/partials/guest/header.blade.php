{{-- The bar above the auth forms. It holds the language and theme switchers. --}}
<header class="flex items-center justify-end gap-2 px-4 py-3 text-sm">
    @if (count(config('admin.locales')) > 1)
        {{-- admin.js replaces this form with the same dropdown as the admin topbar. --}}
        <div data-admin-locale-switcher class="w-36 max-w-[38vw]">
            <form method="POST" action="{{ route('admin.locale.update') }}" class="flex items-center gap-2">
                @csrf
                <label for="admin-locale" class="sr-only">{{ __('admin::ui.language') }}</label>
                <select
                    id="admin-locale"
                    name="locale"
                    onchange="this.form.submit()"
                    class="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink"
                >
                    @foreach (config('admin.locales') as $locale => $name)
                        <option value="{{ $locale }}" @selected($locale === app()->getLocale())>{{ $name }}</option>
                    @endforeach
                </select>
                <noscript>
                    <button type="submit" class="text-accent hover:underline">{{ __('admin::ui.apply_language') }}</button>
                </noscript>
            </form>
        </div>
    @endif

    <button
        type="button"
        data-theme-toggle
        onclick="window.AdminTheme.toggle()"
        class="inline-flex size-[2.375rem] flex-none cursor-pointer items-center justify-center rounded-md border border-line bg-surface text-muted shadow-control transition-colors hover:bg-raised hover:text-ink"
        aria-label="{{ __('admin::ui.toggle_theme') }}"
        title="{{ __('admin::ui.toggle_theme') }}"
    >
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor" />
        </svg>
    </button>
</header>
