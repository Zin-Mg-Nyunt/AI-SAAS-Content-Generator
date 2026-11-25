<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import LandingFeatures from '@/components/landing/LandingFeatures.vue';
import LandingHero from '@/components/landing/LandingHero.vue';
import LandingHowItWorks from '@/components/landing/LandingHowItWorks.vue';
import LandingTemplates from '@/components/landing/LandingTemplates.vue';
import LandingNavbar from '@/components/landing/LandingNavbar.vue';
import LandingPricing from '@/components/landing/LandingPricing.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { useActiveSection } from '@/composables/useActiveSection';
import { landingSections } from '@/lib/landing';
import type { LandingPageProps } from '@/types';

/**
 * Landing page (HLD A4): one scrolling page with nine sections.
 * Built: navbar, hero, maintenance banner (A1.2), features, how it works (A1.3),
 * templates (A1.4), pricing (A1.5). About and contact are placeholders until A1.6.
 */
const props = defineProps<LandingPageProps>();

/** Sections not built yet (A1.6). */
const placeholderSections = landingSections.filter(
    (section) =>
        !['features', 'how-it-works', 'templates', 'pricing'].includes(
            section.id,
        ),
);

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
            <LandingFeatures />
            <LandingHowItWorks />
            <LandingTemplates
                :categories="props.categories"
                :templates="props.templates"
                :templates-error="props.templatesError"
                :settings="props.settings"
            />
            <LandingPricing
                :packages="props.packages"
                :packages-error="props.packagesError"
                :settings="props.settings"
            />

            <section
                v-for="section in placeholderSections"
                :id="section.id"
                :key="section.id"
                class="scroll-mt-16 border-t border-border px-6 py-16"
            >
                <div class="mx-auto max-w-300">
                    <h2 class="text-2xl font-semibold">{{ section.label }}</h2>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Built in A1.6.
                    </p>
                </div>
            </section>
        </main>
    </div>
</template>
