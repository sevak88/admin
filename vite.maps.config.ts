import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

/**
 * Builds the map drivers and Leaflet into dist/admin-maps.js, loaded only when a form or page shows a map.
 *
 * Vue comes from window.Admin.Vue, as for plugins. Leaflet's stylesheet is inlined and added
 * when the first map mounts. Tailwind classes are compiled into admin.css by the main build.
 */
export default defineConfig({
    plugins: [
        vue(),
        {
            // Leaflet's stylesheet would inline the layers control's and default marker's images, which the drivers never show.
            name: 'admin-leaflet-without-images',
            enforce: 'pre',
            transform: (code, id) => (id.includes('leaflet/dist/leaflet.css') ? code.replace(/url\(images\/[^)]+\)/g, 'none') : undefined),
        },
    ],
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
            entry: 'resources/js/maps.ts',
            formats: ['iife'],
            name: 'AdminMaps',
            fileName: () => 'admin-maps.js',
        },
        rollupOptions: {
            external: ['vue'],
            output: { globals: { vue: 'Admin.Vue' } },
        },
    },
});
