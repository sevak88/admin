{{-- The Cloudflare Turnstile check of an auth form, with its error. Nothing while admin.turnstile does not cover the page. --}}
@props(['page'])

@if (\WebtopUs\Admin\Support\Turnstile::protects($page))
    <div>
        {{-- The height is kept free, so the button does not move when the widget appears. --}}
        <div
            data-admin-turnstile
            data-site-key="{{ \WebtopUs\Admin\Support\Turnstile::siteKey() }}"
            data-page-action="{{ \WebtopUs\Admin\Support\Turnstile::action($page) }}"
            style="min-height: 65px"
        ></div>
        <noscript><p class="text-sm text-danger">{{ __('admin::auth.turnstile_needs_javascript') }}</p></noscript>
        @error(\WebtopUs\Admin\Support\Turnstile::FIELD)
            <p role="alert" class="mt-1 text-sm text-danger">{{ $message }}</p>
        @enderror
    </div>

    <script>
        // Drawn by hand rather than by class name, so it follows the admin's theme switch and fits narrow phones.
        window.adminTurnstileReady = function () {
            var box = document.querySelector('[data-admin-turnstile]');
            var theme, widget;

            function draw() {
                if (theme === window.AdminTheme.current()) {
                    return;
                }

                if (widget !== undefined) {
                    window.turnstile.remove(widget);
                }

                theme = window.AdminTheme.current();
                widget = window.turnstile.render(box, {
                    sitekey: box.dataset.siteKey,
                    action: box.dataset.pageAction,
                    language: document.documentElement.lang.toLowerCase(),
                    size: box.clientWidth < 300 ? 'compact' : 'flexible',
                    theme: theme,
                });
            }

            draw();
            new MutationObserver(draw).observe(document.documentElement, { attributeFilter: ['data-theme'] });
        };
    </script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&amp;onload=adminTurnstileReady" async defer></script>
@endif
