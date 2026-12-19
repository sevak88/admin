import type { MapPoint } from '@/types';

/** The zoom a map shows a placed marker at, close enough to see the street. */
export const MARKER_ZOOM = 15;

/** Round to 7 decimals, about a centimetre, as the server stores points. */
export function roundedPoint(lat: number, lng: number): MapPoint {
    return { lat: Math.round(lat * 1e7) / 1e7, lng: Math.round(lng * 1e7) / 1e7 };
}

export function samePoint(first: MapPoint | null, second: MapPoint | null): boolean {
    return first === second || (first !== null && second !== null && first.lat === second.lat && first.lng === second.lng);
}

/** The marker pin, drawn in the accent colour, so it follows the brand and both themes. */
export const PIN_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="40" viewBox="0 0 32 40" aria-hidden="true">' +
    '<path d="M16 1C7.7 1 1 7.6 1 15.8 1 26.9 16 39 16 39s15-12.1 15-23.2C31 7.6 24.3 1 16 1Z" fill="var(--admin-accent, #2450c9)" stroke="#fff" stroke-width="2"/>' +
    '<circle cx="16" cy="15.5" r="5.5" fill="#fff"/></svg>';
