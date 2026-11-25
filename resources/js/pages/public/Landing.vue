<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import LandingAbout from '@/components/landing/LandingAbout.vue';
import LandingContact from '@/components/landing/LandingContact.vue';
import LandingFeatures from '@/components/landing/LandingFeatures.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingHero from '@/components/landing/LandingHero.vue';
import LandingHowItWorks from '@/components/landing/LandingHowItWorks.vue';
import LandingNavbar from '@/components/landing/LandingNavbar.vue';
import LandingPricing from '@/components/landing/LandingPricing.vue';
import LandingTemplates from '@/components/landing/LandingTemplates.vue';
import LegalDialog from '@/components/landing/LegalDialog.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { useActiveSection } from '@/composables/useActiveSection';
import { landingSections } from '@/lib/landing';
import type { LandingPageProps } from '@/types';

/**
 * Landing page (HLD A4): one scrolling page with nine sections, all data from
 * props (settings, categories, templates, packages). Terms and Privacy open as
 * dialogs from the footer, or directly via /#terms and /#privacy (HLD A3 P1a/P1b).
 */
const props = defineProps<LandingPageProps>();

const activeSection = useActiveSection(
    landingSections.map((section) => section.id),
);

type LegalDocument = 'terms' | 'privacy';

const legalDocument = ref<LegalDocument | null>(null);

function setHash(hash: string): void {
    const url = `${window.location.pathname}${window.location.search}${hash}`;

    history.replaceState(history.state, '', url);
}

function openLegal(document: LegalDocument): void {
    legalDocument.value = document;
    setHash(`#${document}`);
}

function closeLegal(): void {
    legalDocument.value = null;
    setHash('');
}

function syncLegalFromHash(): void {
    const hash = window.location.hash.slice(1);

    if (hash === 'terms' || hash === 'privacy') {
        legalDocument.value = hash;
    }
}

onMounted(() => {
    syncLegalFromHash();
    window.addEventListener('hashchange', syncLegalFromHash);
});

onBeforeUnmount(() => {
    window.removeEventListener('hashchange', syncLegalFromHash);
});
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
            <LandingAbout :site-name="props.settings.site_name" />
            <LandingContact :settings="props.settings" />
        </main>

        <LandingFooter :settings="props.settings" @open-legal="openLegal" />

        <LegalDialog
            :document="legalDocument"
            :site-name="props.settings.site_name"
            @close="closeLegal"
        />
    </div>
</template>
