import AppChartCanvas from '@/components/AppChartCanvas.vue';

/**
 * Entry for dist/admin-charts.js, which vite.charts.config.ts builds apart from admin.js.
 *
 * It bundles Chart.js and uses the admin's copy of Vue from window.Admin.Vue, like a plugin,
 * so the dashboard loads it only when a chart widget shows.
 */
export default AppChartCanvas;
