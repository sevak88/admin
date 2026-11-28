import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

/**
 * Builds the chart component and Chart.js into dist/admin-charts.js, loaded only when a dashboard shows a chart.
 *
 * Vue comes from window.Admin.Vue, as for plugins. Its Tailwind classes are
 * compiled into admin.css by the main build, which scans all of resources/js.
 */
export default defineConfig({
    plugins: [vue()],
    publicDir: false,
    define: { 'process.env.NODE_ENV': '"production"' },
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: false,
        lib: {
            entry: 'resources/js/charts.ts',
            formats: ['iife'],
            name: 'AdminChartCanvas',
            fileName: () => 'admin-charts.js',
        },
        rollupOptions: {
            external: ['vue'],
            output: { globals: { vue: 'Admin.Vue' }, exports: 'default' },
        },
    },
});
