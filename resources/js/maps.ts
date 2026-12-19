import GoogleMap from '@/maps/GoogleMap.vue';
import LeafletMap from '@/maps/LeafletMap.vue';

/**
 * Entry for dist/admin-maps.js, which vite.maps.config.ts builds apart from admin.js.
 *
 * It bundles Leaflet and uses the admin's copy of Vue from window.Admin.Vue, like a plugin,
 * and registers the `leaflet` and `google` map drivers. Google's own script is loaded from Google when a Google map mounts.
 */
window.Admin.map('leaflet', LeafletMap);
window.Admin.map('google', GoogleMap);
