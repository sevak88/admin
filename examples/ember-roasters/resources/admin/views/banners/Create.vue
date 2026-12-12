<!-- The welcome page before the banner form. BannerResource names it in views() for the create screen. -->
<script setup>
import { ref } from 'vue';

const { AppButton, icon } = window.Admin;
const hasStarted = ref(false);

const steps = [
    { icon: 'image', title: 'Pick a photo', text: 'Wide photos work best, 1600 by 600 pixels.' },
    { icon: 'type', title: 'Keep the title short', text: 'Five words or fewer fit on a phone.' },
    { icon: 'calendar', title: 'Choose the dates', text: 'The banner appears and leaves by itself.' },
];
</script>

<template>
    <!-- The slot is the admin's own create form. -->
    <slot v-if="hasStarted" />
    <section v-else class="banner-welcome">
        <h1>Make a banner people stop for</h1>
        <p>Banners greet visitors on the home page, in the shop and at the top of the newsletter.</p>
        <ol>
            <li v-for="step in steps" :key="step.title">
                <component :is="icon(step.icon)" class="banner-welcome__icon" aria-hidden="true" />
                <h2>{{ step.title }}</h2>
                <p>{{ step.text }}</p>
            </li>
        </ol>
        <AppButton variant="primary" @click="hasStarted = true">Create a banner</AppButton>
    </section>
</template>

<style>
.banner-welcome { max-width: 56rem; padding: 2.5rem; border-radius: 0.75rem; background: var(--admin-surface); box-shadow: var(--admin-shadow); }
.banner-welcome h1 { font-size: 1.75rem; font-weight: 600; }
.banner-welcome p { margin-top: 0.5rem; color: var(--admin-muted); }
.banner-welcome ol { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: 1rem; margin: 2rem 0; }
.banner-welcome li { padding: 1.25rem; border-radius: 0.5rem; background: var(--admin-raised); }
.banner-welcome h2 { margin-top: 0.75rem; font-weight: 600; }
.banner-welcome li p { margin-top: 0.25rem; font-size: 0.875rem; }
.banner-welcome__icon { width: 1.5rem; height: 1.5rem; color: var(--admin-accent); }
</style>
