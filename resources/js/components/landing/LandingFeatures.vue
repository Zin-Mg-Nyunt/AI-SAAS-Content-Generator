<script setup lang="ts">
import {
    Coins,
    History,
    Languages,
    LayoutTemplate,
    Palette,
    ShieldCheck,
    Sparkles,
    Zap,
} from '@lucide/vue';
import LandingSection from '@/components/landing/LandingSection.vue';
import LandingSectionHeader from '@/components/landing/LandingSectionHeader.vue';

/** Features (HLD A4.2 §3): eight static cards; not admin-managed. */
const features = [
    {
        icon: LayoutTemplate,
        title: 'Multiple Content Templates',
        description:
            'Ready-made templates for social media, blogs, e-commerce, email, ads and business writing.',
    },
    {
        icon: Palette,
        title: 'Custom Writing Tones',
        description:
            'Use our tones or teach your own with a sample of your writing.',
    },
    {
        icon: Languages,
        title: 'English and Burmese Output',
        description:
            'Generate content in English or Burmese from the same simple screen.',
    },
    {
        icon: Sparkles,
        title: 'AI-Powered Generation',
        description:
            'Each template carries expert instructions, so you only describe the topic.',
    },
    {
        icon: Zap,
        title: 'Streaming Generation',
        description:
            'Watch your content appear as it is written, with no long waits on a blank screen.',
    },
    {
        icon: History,
        title: 'Content Editing and History',
        description:
            'Every result is saved. Search, edit with a rich text editor, copy or export.',
    },
    {
        icon: Coins,
        title: 'Credit-Based Usage',
        description:
            'Pay only for content you receive. One credit per generation, no subscription.',
    },
    {
        icon: ShieldCheck,
        title: 'Reliable Generation',
        description:
            'Requests are queued fairly, and you only pay for complete content: if a generation fails or is cut off, the credit comes back automatically.',
    },
];
</script>

<template>
    <LandingSection id="features" tone="surface">
        <LandingSectionHeader
            title-id="features-title"
            eyebrow="Features"
            title="Everything you need to write faster"
            subtitle="Templates do the prompt engineering. You bring the topic."
        />

        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <li
                v-for="feature in features"
                :key="feature.title"
                class="flex flex-col gap-3 rounded-lg border border-border bg-card p-5 shadow-sm"
            >
                <span
                    class="flex size-9 items-center justify-center rounded-md bg-accent text-accent-foreground"
                    aria-hidden="true"
                >
                    <component :is="feature.icon" class="size-4.5" />
                </span>
                <h3 class="text-[15px] font-semibold">{{ feature.title }}</h3>
                <p class="text-[13px] leading-5 text-muted-foreground">
                    {{ feature.description }}
                </p>
            </li>
        </ul>
    </LandingSection>
</template>
