import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [vue(), tailwindcss()],
    // The favicons and app icons, copied as they are next to admin.js.
    publicDir: 'resources/icons',
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        // vite.editor.config.ts builds the rich text editor separately, so admin.js must not split.
        cssCodeSplit: false,
        rollupOptions: {
            input: 'resources/js/app.ts',
            output: {
                entryFileNames: 'admin.js',
                assetFileNames: 'admin[extname]',
            },
        },
    },
});
