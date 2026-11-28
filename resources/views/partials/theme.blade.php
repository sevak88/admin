{{-- The theme script. It applies the saved light or dark theme before the page draws, and defines window.AdminTheme. --}}
<script>
    (function () {
        var key = 'admin-theme';
        var root = document.documentElement;

        function stored() {
            try {
                return localStorage.getItem(key);
            } catch (error) {
                return null;
            }
        }

        function current() {
            var theme = stored();

            if (theme === 'light' || theme === 'dark') {
                return theme;
            }

            return matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        if (stored() === 'light' || stored() === 'dark') {
            root.dataset.theme = stored();
        }

        window.AdminTheme = {
            current: current,
            toggle: function () {
                var theme = current() === 'dark' ? 'light' : 'dark';

                root.dataset.theme = theme;

                try {
                    localStorage.setItem(key, theme);
                } catch (error) {
                    // The choice still applies to this page when storage is blocked.
                }

                return theme;
            },
        };
    })();
</script>
