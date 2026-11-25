<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import LandingHero from '@/components/landing/LandingHero.vue';
import LandingNavbar from '@/components/landing/LandingNavbar.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { useActiveSection } from '@/composables/useActiveSection';
import { landingSections } from '@/lib/landing';
import type { LandingPageProps } from '@/types';

/**
 * Landing page (HLD A4): one scrolling page with nine sections.
 * Navbar, hero and maintenance banner are built (A1.2); the remaining sections
 * are placeholders filled in by A1.3–A1.6.
 */
const props = defineProps<LandingPageProps>();

const activeSection = useActiveSection(
    landingSections.map((section) => section.id),
);
</script>

<template>
    <Head :title="props.settings.site_name">
        <meta name="description" :content="props.settings.description" />
    </Head>

    <div id="top" class="flex flex-col">
        <MaintenanceBanner
            v-if="props.settings.maintenance.enabled"
            :message="props.settings.maintenance.message"
        />
        <LandingNavbar
            :settings="props.settings"
            :active-section="activeSection"
        />

        <main>
            <LandingHero :settings="props.settings" />

            <section
                v-for="section in landingSections"
                :id="section.id"
                :key="section.id"
                class="scroll-mt-16 border-t border-border px-6 py-16"
            >
                <div class="mx-auto max-w-300">
                    <h2 class="text-2xl font-semibold">{{ section.label }}</h2>
                    <p
                        v-if="section.id === 'templates'"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        {{ props.categories.length }} categories ·
                        {{ props.templates.length }} templates
                        <span v-if="props.templatesError"> · load error</span>
                    </p>
                    <p
                        v-else-if="section.id === 'pricing'"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        {{ props.packages.length }} packages
                        <span v-if="props.packagesError"> · load error</span>
                    </p>
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        Built in A1.3–A1.6.
                    </p>
                </div>
            </section>
        </main>
    </div>
</template>
