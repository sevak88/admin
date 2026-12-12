<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { useRouter } from 'vue-router';

/**
 * Shows a Blade view the server rendered for a screen. The HTML is the host's own template, so it is trusted,
 * and its scripts run as they would on a page.
 */
const props = defineProps<{ html: string; uriKey: string; screen: string; recordId: string | null }>();

const router = useRouter();
const container = ref<HTMLElement>();
let renderNumber = 0;

const scriptTypes = ['', 'module', 'text/javascript', 'application/javascript'];

/**
 * Browsers never run scripts added as HTML, so each is replaced by a new element, in order, waiting for files to load.
 */
async function runScripts(element: HTMLElement, isCurrent: () => boolean): Promise<void> {
    for (const inert of Array.from(element.querySelectorAll('script'))) {
        if (!scriptTypes.includes(inert.type)) {
            continue;
        }

        const script = document.createElement('script');

        for (const attribute of Array.from(inert.attributes)) {
            script.setAttribute(attribute.name, attribute.value);
        }

        script.async = inert.hasAttribute('async');
        script.textContent = inert.textContent;

        const finished = new Promise<void>((resolve) => {
            if (script.async || (!script.src && script.type !== 'module')) {
                resolve();

                return;
            }

            script.addEventListener('load', () => resolve());
            script.addEventListener('error', () => resolve());
        });

        inert.replaceWith(script);
        await finished;

        if (!isCurrent()) {
            return;
        }
    }
}

/**
 * The event tells scripts loaded once, such as a module, that the view is on the page again.
 */
async function show(): Promise<void> {
    const element = container.value;

    if (!element) {
        return;
    }

    renderNumber += 1;

    const number = renderNumber;
    const isCurrent = () => number === renderNumber;

    element.innerHTML = props.html;
    await runScripts(element, isCurrent);

    if (isCurrent()) {
        document.dispatchEvent(
            new CustomEvent('admin:view', { detail: { element, resource: props.uriKey, screen: props.screen, recordId: props.recordId } }),
        );
    }
}

/**
 * Links to admin pages open without reloading the app. Everything else, such as a download, is left to the browser.
 */
function followLink(event: MouseEvent): void {
    const link = (event.target as Element).closest<HTMLAnchorElement>('a[href]');

    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const base = window.AdminConfig.basePath.replace(/\/$/, '');
    const isInAdmin = link.origin === window.location.origin && (link.pathname === base || link.pathname.startsWith(`${base}/`));
    const isSamePageAnchor = link.hash !== '' && link.pathname === window.location.pathname && link.search === window.location.search;

    if (!isInAdmin || isSamePageAnchor || link.hasAttribute('download') || (link.target !== '' && link.target !== '_self')) {
        return;
    }

    const target = `${link.pathname.slice(base.length) || '/'}${link.search}${link.hash}`;

    if (router.resolve(target).name === 'not-found') {
        return;
    }

    event.preventDefault();
    void router.push(target);
}

watch([container, () => props.html], show, { flush: 'post' });

onBeforeUnmount(() => {
    renderNumber += 1;
});
</script>

<template>
    <div ref="container" @click="followLink" />
</template>
