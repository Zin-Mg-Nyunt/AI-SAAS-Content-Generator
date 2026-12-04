<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';

/** Left brand panel of the auth page (Authentication design): desktop only. */
defineProps<{
    siteName: string;
    signupBonus: number;
}>();
</script>

<template>
    <aside
        class="relative hidden flex-col justify-between bg-primary p-10 text-primary-foreground lg:flex"
    >
        <a
            href="/"
            class="flex items-center gap-1 self-start rounded-md focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none [&_div:first-child]:bg-white/15"
        >
            <AppLogo :name="siteName" />
        </a>

        <div class="flex max-w-md flex-col gap-6">
            <h2 class="text-3xl leading-tight font-semibold tracking-tight">
                Create on-brand content in seconds, not hours
            </h2>
            <p class="text-base text-primary-foreground/90">
                Templates for every channel, your own writing tones, and output
                in English or Burmese.
            </p>
            <ul class="flex flex-col gap-2.5 text-sm">
                <li class="flex items-center gap-2">
                    <CircleCheck class="size-4" aria-hidden="true" />
                    {{ signupBonus }} free credits after you verify your email
                </li>
                <li class="flex items-center gap-2">
                    <CircleCheck class="size-4" aria-hidden="true" />
                    Pay only for completed content
                </li>
                <li class="flex items-center gap-2">
                    <CircleCheck class="size-4" aria-hidden="true" />
                    No subscription
                </li>
            </ul>
            <figure
                class="rounded-lg border border-white/20 bg-white/10 p-4"
                aria-hidden="true"
            >
                <figcaption class="text-xs text-primary-foreground/70">
                    Instagram Caption · Casual · Burmese
                </figcaption>
                <p lang="my" class="mt-1 text-[15px]">
                    မနက်ခင်း ကော်ဖီတစ်ခွက်နဲ့ စတင်လိုက်ပါ ☕ ရွှေကဖေးမှာ
                    ကြိုဆိုပါတယ်။
                </p>
            </figure>
        </div>

        <span />
    </aside>
</template>
