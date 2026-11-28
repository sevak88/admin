import type { Component } from 'vue';

let pendingChart: Promise<Component> | null = null;

/**
 * Load dist/admin-charts.js once, and resolve with the chart component it defines.
 *
 * A failed load is forgotten, so the next chart tries again.
 */
export function loadChartCanvas(): Promise<Component> {
    pendingChart ??= new Promise<Component>((resolve, reject) => {
        const chartsUrl = window.AdminConfig.chartsUrl;

        if (!chartsUrl) {
            reject(new Error('The charts asset is missing.'));

            return;
        }

        const script = document.createElement('script');

        script.src = chartsUrl;
        script.onload = () => (window.AdminChartCanvas ? resolve(window.AdminChartCanvas) : reject(new Error('The charts did not load.')));
        script.onerror = () => reject(new Error('The charts did not load.'));
        document.head.append(script);
    }).catch((error: unknown) => {
        pendingChart = null;

        throw error;
    });

    return pendingChart;
}
