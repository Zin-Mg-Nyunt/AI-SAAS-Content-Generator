<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { AlertCircle, Check, CreditCard, Info, RotateCw } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import LandingSection from '@/components/landing/LandingSection.vue';
import LandingSectionHeader from '@/components/landing/LandingSectionHeader.vue';
import PricingCard from '@/components/landing/PricingCard.vue';
import { Button } from '@/components/ui/button';
import type { LandingPageProps } from '@/types';

/**
 * Pricing (HLD A4.2 §6): active credit packages from the database, centred, up to
 * four per row. Prices are never written in code. Empty and load-error states per A4.4.
 */
defineProps<{
    packages: LandingPageProps['packages'];
    packagesError: boolean;
    settings: LandingPageProps['settings'];
}>();

const page = usePage();
const isRetrying = ref(false);

/** Reloads only the package props (HLD A4.4 error handling). */
function retry(): void {
    router.reload({
        only: ['packages', 'packagesError'],
        onStart: () => (isRetrying.value = true),
        onFinish: () => (isRetrying.value = false),
    });
}
</script>

<template>
    <LandingSection id="pricing">
        <LandingSectionHeader
            title-id="pricing-title"
            eyebrow="Pricing"
            title="Simple credit packs. No subscription."
            subtitle="1 credit = 1 completed piece of content. Failed or cut-off generations are free."
        />

        <div
            v-if="packagesError"
            role="alert"
            class="mx-auto flex max-w-md flex-col items-center gap-3 rounded-lg border border-border bg-card px-6 py-8 text-center shadow-sm"
        >
            <AlertCircle class="size-6 text-danger" aria-hidden="true" />
            <p class="text-sm font-medium">Couldn't load pricing.</p>
            <Button variant="outline" :disabled="isRetrying" @click="retry">
                <RotateCw
                    class="size-4"
                    :class="isRetrying ? 'animate-spin' : ''"
                />
                Retry
            </Button>
        </div>

        <div
            v-else-if="packages.length === 0"
            class="mx-auto w-full max-w-2xl rounded-lg border border-border bg-card shadow-sm"
        >
            <EmptyState
                title="Pricing will be announced soon"
                :description="`New accounts get ${settings.signup_bonus} free credits after verifying their email.`"
                :icon="CreditCard"
            />
        </div>

        <template v-else>
            <ul class="flex flex-wrap justify-center gap-4">
                <li
                    v-for="pack in packages"
                    :key="pack.id"
                    class="w-full sm:w-[calc(50%-0.5rem)] lg:w-72"
                >
                    <PricingCard :pack="pack" :settings="settings" />
                </li>
            </ul>

            <div
                class="flex flex-col items-center justify-center gap-3 text-[13px] sm:flex-row sm:gap-6"
            >
                <p
                    v-if="!page.props.auth.user"
                    class="inline-flex items-center gap-1.5 text-muted-foreground"
                >
                    <Check class="size-4" aria-hidden="true" />
                    New accounts get {{ settings.signup_bonus }} free credits
                    after verifying their email
                </p>
                <p
                    v-if="settings.stripe_test_mode"
                    class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-3 py-1 text-warning"
                >
                    <Info class="size-4" aria-hidden="true" />
                    Demo payments: use Stripe test cards, no real money is
                    charged
                </p>
            </div>
        </template>
    </LandingSection>
</template>
