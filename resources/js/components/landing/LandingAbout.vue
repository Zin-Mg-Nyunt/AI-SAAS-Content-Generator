<script setup lang="ts">
import { Check, Coins, Languages, Palette, PenLine, Zap } from '@lucide/vue';
import LandingSection from '@/components/landing/LandingSection.vue';

/**
 * About (HLD A4.2 §7): purpose, audience and value next to a simple illustration.
 * The copy is a development placeholder; the owner supplies it before launch (G-34).
 */
defineProps<{
    siteName: string;
}>();

const values = [
    { icon: Zap, title: 'Faster content.', text: 'Minutes, not hours.' },
    {
        icon: Palette,
        title: 'Consistent tone.',
        text: 'Your voice, every time.',
    },
    {
        icon: Languages,
        title: 'Burmese support.',
        text: 'Native-script output.',
    },
    { icon: Coins, title: 'Pay per use.', text: 'No subscription.' },
];
</script>

<template>
    <LandingSection id="about" tone="surface">
        <div class="grid items-center gap-12 lg:grid-cols-2">
            <div class="flex flex-col gap-5">
                <p
                    class="text-xs font-semibold tracking-wider text-link uppercase"
                >
                    About us
                </p>
                <h2
                    id="about-title"
                    class="text-2xl leading-8 font-semibold tracking-tight sm:text-3xl"
                >
                    Built for people who write every day
                </h2>
                <p class="text-base leading-relaxed text-muted-foreground">
                    [About copy — supplied by the owner before launch.]
                    {{ siteName }} helps creators, businesses and marketing
                    teams produce consistent, on-brand content faster, in
                    English and Burmese, and pay only for what they use.
                </p>
                <ul class="grid gap-3 sm:grid-cols-2">
                    <li
                        v-for="value in values"
                        :key="value.title"
                        class="flex items-start gap-2 text-[13px]"
                    >
                        <component
                            :is="value.icon"
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            <strong class="font-semibold">{{
                                value.title
                            }}</strong>
                            <span class="ml-1 text-muted-foreground">{{
                                value.text
                            }}</span>
                        </span>
                    </li>
                </ul>
            </div>

            <!-- Decorative illustration from theme tokens, so it follows dark mode. -->
            <div
                class="relative mx-auto h-64 w-full max-w-md"
                aria-hidden="true"
            >
                <div
                    class="absolute top-0 left-0 h-40 w-4/5 -rotate-3 rounded-xl bg-accent"
                />
                <div
                    class="absolute top-6 left-1/6 w-3/4 rounded-xl border border-border bg-card p-4 shadow-md"
                >
                    <span
                        class="flex size-7 items-center justify-center rounded-md bg-accent text-accent-foreground"
                    >
                        <PenLine class="size-3.5" />
                    </span>
                    <div class="mt-3 flex flex-col gap-2">
                        <span class="h-2 w-5/6 rounded-full bg-muted" />
                        <span class="h-2 w-4/6 rounded-full bg-muted" />
                        <span class="h-2 w-3/6 rounded-full bg-muted" />
                    </div>
                    <div class="mt-4 flex gap-2">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-medium text-success"
                        >
                            <Check class="size-3" />
                            Saved
                        </span>
                        <span
                            class="rounded-full bg-secondary px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                            >English</span
                        >
                    </div>
                </div>
                <p
                    lang="my"
                    class="absolute right-0 bottom-0 rounded-xl border border-border bg-card px-4 py-3 text-[15px] shadow-md"
                >
                    ကော်ဖီအသစ် လာပါပြီ ☕
                </p>
            </div>
        </div>
    </LandingSection>
</template>
