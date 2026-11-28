import { readonly, ref } from 'vue';

/** Below the `sm` breakpoint, the same query the list and record pages use for their phone layouts. */
const phoneQuery = window.matchMedia('(max-width: 39.98rem)');
const matchesPhone = ref(phoneQuery.matches);

phoneQuery.addEventListener('change', (event) => {
    matchesPhone.value = event.matches;
});

/**
 * Whether the screen is phone width. One listener serves every component, so it is never removed.
 */
export const isPhoneLayout = readonly(matchesPhone);
