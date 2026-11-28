import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

/**
 * Builds TipTap, the default rich text editor, into dist/admin-editor.js, loaded only when a form shows a TipTap field.
 * It registers itself with window.Admin.editor() when it loads.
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
            entry: 'resources/js/editor.ts',
            formats: ['iife'],
            name: 'AdminEditor_tiptap',
            fileName: () => 'admin-editor.js',
        },
        rollupOptions: {
            external: ['vue'],
            output: { globals: { vue: 'Admin.Vue' } },
        },
    },
});
