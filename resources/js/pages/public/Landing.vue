<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { LandingPageProps } from '@/types';

/**
 * Landing page (HLD A4): one scrolling page with nine sections.
 * A1.1 frame — sections are filled in by A1.2–A1.6.
 */
const props = defineProps<LandingPageProps>();

const sections = [
    { id: 'features', title: 'Features' },
    { id: 'how-it-works', title: 'How It Works' },
    { id: 'templates', title: 'Templates' },
    { id: 'pricing', title: 'Pricing' },
    { id: 'about', title: 'About' },
    { id: 'contact', title: 'Contact' },
];
</script>

<template>
    <Head :title="props.settings.site_name">
        <meta name="description" :content="props.settings.description" />
    </Head>

    <div class="flex flex-col">
        <header
            class="border-b border-border bg-card px-6 py-4 text-sm font-semibold"
        >
            {{ props.settings.site_name }} — navbar and hero arrive in A1.2
        </header>

        <section
            v-for="section in sections"
            :id="section.id"
            :key="section.id"
            class="border-b border-border px-6 py-12"
        >
            <h2 class="text-2xl font-semibold">{{ section.title }}</h2>
            <p
                v-if="section.id === 'templates'"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ props.categories.length }} categories ·
                {{ props.templates.length }} templates
                <span v-if="props.templatesError"> · load error</span>
            </p>
            <p
                v-if="section.id === 'pricing'"
                class="mt-2 text-sm text-muted-foreground"
            >
                {{ props.packages.length }} packages
                <span v-if="props.packagesError"> · load error</span>
            </p>
        </section>
    </div>
</template>
