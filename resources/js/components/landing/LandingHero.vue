<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { computed } from 'vue';
import HeroPreview from '@/components/landing/HeroPreview.vue';
import NavButton from '@/components/NavButton.vue';
import { Button } from '@/components/ui/button';
import { scrollToSection } from '@/composables/useActiveSection';
import { landingAuthLinks } from '@/lib/landing';
import type { PublicSiteSettings } from '@/types';

/** Landing hero (HLD A4.2 §2): copy left, product preview right; stacked on mobile. */
const props = defineProps<{
    settings: PublicSiteSettings;
}>();

const page = usePage();
const links = computed(() =>
    landingAuthLinks(page.props.auth.user, props.settings),
);
</script>

<template>
    <section class="px-4 pt-10 pb-16 sm:px-6 lg:pt-16 lg:pb-24">
        <div
            class="mx-auto grid max-w-300 items-center gap-10 md:grid-cols-2 md:gap-8 lg:gap-16"
        >
            <div class="flex flex-col items-start gap-6">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-accent px-3 py-1 text-xs font-medium text-accent-foreground"
                >
                    <Languages class="size-3.5" />
                    English &amp; Burmese output
                </span>

                <h1
                    class="text-4xl leading-tight font-semibold tracking-tight lg:text-5xl lg:leading-[56px]"
                >
                    Create on-brand content in seconds, not hours
                </h1>

                <p
                    class="max-w-xl text-base leading-relaxed text-muted-foreground"
                >
                    Pick a template, describe your topic, choose a tone and
                    language (English or Burmese), and watch your content write
                    itself. Built for creators, businesses and marketing teams.
                </p>

                <div
                    class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:flex-wrap"
                >
                    <NavButton
                        :href="links.heroPrimary"
                        size="lg"
                        class="w-full sm:w-auto"
                    >
                        <template v-if="links.kind === 'guest'">
                            Get Started — {{ settings.signup_bonus }} free
                            credits
                        </template>
                        <template v-else>Start generating</template>
                    </NavButton>
                    <Button
                        variant="outline"
                        size="lg"
                        class="w-full sm:w-auto"
                        @click="scrollToSection('templates')"
                    >
                        Explore Templates
                    </Button>
                </div>

                <p
                    v-if="links.kind === 'guest'"
                    class="max-w-md text-xs text-subtle-foreground"
                >
                    Free credits are added after you verify your email. 1 credit
                    per completed piece. No subscription.
                </p>
            </div>

            <HeroPreview />
        </div>
    </section>
</template>
