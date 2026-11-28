<!-- A link to the live shop beside the dashboard's welcome heading, added to the dashboard.actions slot in index.js. -->
<script setup>
const { icon } = window.Admin;
const ExternalLink = icon('external-link');
</script>

<template>
    <a class="admin-shop-link" href="https://emberroasters.example" target="_blank" rel="noopener">
        <component :is="ExternalLink" class="admin-shop-link__icon" aria-hidden="true" />
        Open the shop
    </a>
</template>

<style>
.admin-shop-link {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 0.875rem;
    border: 1px solid var(--admin-line);
    border-radius: 0.375rem;
    background: var(--admin-surface);
    box-shadow: var(--admin-control-shadow);
    color: var(--admin-ink);
    font-size: 0.875rem;
    font-weight: 500;
    white-space: nowrap;
}

.admin-shop-link:hover {
    background: var(--admin-raised);
}

.admin-shop-link__icon {
    width: 1rem;
    height: 1rem;
    color: var(--admin-muted);
}
</style>
