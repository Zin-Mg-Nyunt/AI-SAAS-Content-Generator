<script setup lang="ts">
import LandingSection from '@/components/landing/LandingSection.vue';
import LandingSectionHeader from '@/components/landing/LandingSectionHeader.vue';

/**
 * How It Works (HLD A4.2 §4): five numbered steps joined by a connector line,
 * horizontal on desktop, two rows on tablet and a vertical timeline on mobile.
 */
const steps = [
    { title: 'Choose a Template', description: 'Pick what you want to write.' },
    {
        title: 'Enter a Prompt or Topic',
        description: 'One sentence is enough.',
    },
    {
        title: 'Select Tone and Language',
        description: 'System tone or your own, English or Burmese.',
    },
    {
        title: 'Generate and Receive Content',
        description: 'It streams in as it is written.',
    },
    {
        title: 'Edit, Copy, or Export',
        description:
            'Polish it in the editor, copy it, or export it as a TXT file.',
    },
];
</script>

<template>
    <LandingSection id="how-it-works">
        <LandingSectionHeader
            title-id="how-it-works-title"
            eyebrow="How it works"
            title="From idea to finished copy in five steps"
            subtitle="No prompt writing. No blank page."
        />

        <ol
            class="grid gap-0 sm:grid-cols-3 sm:gap-x-6 sm:gap-y-10 lg:grid-cols-5"
        >
            <li
                v-for="(step, index) in steps"
                :key="step.title"
                class="relative grid grid-cols-[2.5rem_1fr] gap-x-4 pb-8 last:pb-0 sm:flex sm:flex-col sm:gap-3 sm:pb-0"
            >
                <!-- Connector: vertical on mobile, horizontal to the next step on desktop. -->
                <span
                    v-if="index < steps.length - 1"
                    class="absolute top-12 bottom-0 left-5 w-px bg-border sm:hidden lg:top-5 lg:right-0 lg:bottom-auto lg:left-14 lg:block lg:h-px lg:w-auto"
                    aria-hidden="true"
                />
                <span
                    class="relative z-10 flex size-10 items-center justify-center rounded-md bg-primary text-sm font-semibold text-primary-foreground tabular-nums"
                >
                    {{ index + 1 }}
                </span>
                <div class="flex flex-col gap-1 pt-2 sm:pt-0">
                    <h3 class="text-[15px] font-semibold">{{ step.title }}</h3>
                    <p class="text-[13px] leading-5 text-muted-foreground">
                        {{ step.description }}
                    </p>
                </div>
            </li>
        </ol>
    </LandingSection>
</template>
