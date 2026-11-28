import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';

/**
 * Builds one optional rich text editor into dist/admin-editor-{name}.js, chosen with ADMIN_EDITOR=quill or suneditor.
 *
 * Each file registers its editor with window.Admin.editor() when it loads, and adds its own styles,
 * so it needs no Vue and no stylesheet of its own. RichTextField loads it only when a field picks it.
 */
const editor = process.env.ADMIN_EDITOR ?? '';

if (!['quill', 'suneditor'].includes(editor)) {
    throw new Error('Set ADMIN_EDITOR to quill or suneditor.');
}

export default defineConfig({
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
            entry: `resources/js/editors/${editor}.ts`,
            formats: ['iife'],
            name: `AdminEditor_${editor}`,
            fileName: () => `admin-editor-${editor}.js`,
        },
    },
});
