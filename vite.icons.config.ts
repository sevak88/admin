import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig, type Plugin } from 'vite';

type IconNode = [tag: string, attributes: Record<string, string>];

const iconsFolder = fileURLToPath(new URL('./node_modules/lucide-vue-next/dist/esm/icons/', import.meta.url));

/**
 * Read the shapes of every Lucide icon. Aliases re-export another icon, so they hold none and are left out.
 */
function readIcons(): Record<string, IconNode[]> {
    const icons: Record<string, IconNode[]> = {};

    for (const file of readdirSync(iconsFolder).sort()) {
        const match = file.endsWith('.js') ? /createLucideIcon\(\s*"([^"]+)",\s*(\[[\s\S]*\])\s*\)/.exec(readFileSync(iconsFolder + file, 'utf8')) : null;

        if (match) {
            const nodes = new Function(`return ${match[2]}`)() as IconNode[];

            icons[match[1]] = nodes.map(([tag, { key, ...attributes }]) => [tag, attributes]);
        }
    }

    if (Object.keys(icons).length < 1000) {
        throw new Error('Lucide changed how its icons are written, so they could not be read.');
    }

    return icons;
}

/**
 * Gives the entry the icons, and writes their names for the server, so the two always match.
 */
function lucideIcons(): Plugin {
    const icons = readIcons();

    return {
        name: 'admin-lucide-icons',
        resolveId: (id) => (id === 'virtual:lucide-icons' ? `\0${id}` : null),
        load: (id) => (id === '\0virtual:lucide-icons' ? `export default ${JSON.stringify(icons)}` : null),
        generateBundle() {
            this.emitFile({ type: 'asset', fileName: 'admin-icons.json', source: `${JSON.stringify(Object.keys(icons))}\n` });
        },
    };
}

/**
 * Builds the shapes of every Lucide icon into dist/admin-icons.js, loaded only when a page shows an Icon field.
 */
export default defineConfig({
    plugins: [lucideIcons()],
    publicDir: false,
    build: {
        outDir: 'dist',
        emptyOutDir: false,
        lib: {
            entry: 'resources/js/icons.ts',
            formats: ['iife'],
            name: 'AdminIcons',
            fileName: () => 'admin-icons.js',
        },
        rollupOptions: { output: { exports: 'default' } },
    },
});
