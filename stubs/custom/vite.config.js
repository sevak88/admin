import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
    root: fileURLToPath(new URL('.', import.meta.url)),
    plugins: [vue()],
    publicDir: false,
    define: { 'process.env.NODE_ENV': '"production"' },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        lib: {
            entry: 'index.js',
            formats: ['iife'],
            name: 'AdminCustomFields',
            fileName: () => 'custom.js',
            cssFileName: 'custom',
        },
        rollupOptions: {
            external: ['vue'],
            output: { globals: { vue: 'Admin.Vue' } },
        },
    },
});
