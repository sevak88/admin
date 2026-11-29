import { h, shallowRef, type VNode } from 'vue';

export type IconNode = [tag: string, attributes: Record<string, string>];
export type IconSet = Record<string, IconNode[]>;

/** Every Lucide icon once dist/admin-icons.js has loaded, or null before. */
export const iconSet = shallowRef<IconSet | null>(null);

let pending: Promise<IconSet> | null = null;

/**
 * Load dist/admin-icons.js once. A failed load is forgotten, so the next icon tries again.
 */
export function loadIconSet(): Promise<IconSet> {
    pending ??= new Promise<IconSet>((resolve, reject) => {
        const iconsUrl = window.AdminConfig.iconsUrl;

        if (!iconsUrl) {
            reject(new Error('The icons asset is missing.'));

            return;
        }

        const script = document.createElement('script');

        script.src = iconsUrl;
        script.onload = () => {
            if (window.AdminIcons) {
                iconSet.value = window.AdminIcons;
                resolve(window.AdminIcons);
            } else {
                reject(new Error('The icons did not load.'));
            }
        };
        script.onerror = () => reject(new Error('The icons did not load.'));
        document.head.append(script);
    }).catch((error: unknown) => {
        pending = null;

        throw error;
    });

    return pending;
}

/** An icon's words, such as `Shopping Cart` for `shopping-cart`. */
export function iconLabel(name: string): string {
    return name.replace(/-/g, ' ').replace(/(^|\s)\S/g, (letter) => letter.toUpperCase());
}

/** Draw an icon's shapes, in Lucide's own style. */
export function drawIcon(nodes: readonly IconNode[], classes: string): VNode {
    return h(
        'svg',
        {
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            'stroke-width': 2,
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
            class: classes,
            'aria-hidden': 'true',
        },
        nodes.map(([tag, attributes]) => h(tag, attributes)),
    );
}
