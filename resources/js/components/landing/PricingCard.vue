<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Star } from '@lucide/vue';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import NavButton from '@/components/NavButton.vue';
import { Button } from '@/components/ui/button';
import { useVerificationActions } from '@/composables/actions/verification';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { pricingCta } from '@/lib/landing';
import { formatUsd, pricePerCredit } from '@/lib/money';
import type { CreditPackage, PublicSiteSettings } from '@/types';

/**
 * Pricing card (HLD A4.2 §6, A4.4): name, credit amount, price, derived per-credit
 * line and a full-width call to action that depends on the visitor.
 */
const props = defineProps<{
    pack: CreditPackage;
    settings: PublicSiteSettings;
}>();

const page = usePage();
const verification = useVerificationActions();

const cta = computed(() =>
    pricingCta(page.props.auth.user, props.settings, props.pack.id),
);

async function resendVerification(): Promise<void> {
    const result = await verification.resend();

    if (result.ok) {
        toast.success(result.message);
    } else {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

function warnUnverified(): void {
    toast.warning('Verify your email to buy credits', {
        action: { label: 'Resend', onClick: () => void resendVerification() },
    });
}
</script>

<template>
    <article
        class="flex h-full flex-col gap-5 rounded-xl border bg-card p-6"
        :class="
            pack.is_highlighted
                ? 'border-primary shadow-xl ring-1 ring-primary/20'
                : 'border-border shadow-lg'
        "
    >
        <header class="flex items-center justify-between gap-2">
            <h3 class="text-[15px] font-semibold">{{ pack.name }}</h3>
            <span
                v-if="pack.is_highlighted"
                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-accent px-2 py-0.5 text-xs font-medium whitespace-nowrap text-accent-foreground"
            >
                <Star class="size-3" aria-hidden="true" />
                Best value for most
            </span>
        </header>

        <p class="flex items-baseline gap-1.5">
            <span class="text-4xl font-semibold tracking-tight tabular-nums">{{
                pack.credits.toLocaleString()
            }}</span>
            <span class="text-sm text-muted-foreground">credits</span>
        </p>

        <div>
            <p class="text-lg font-semibold tabular-nums">
                {{ formatUsd(pack.price_cents) }}
            </p>
            <p class="text-xs text-subtle-foreground tabular-nums">
                {{ pricePerCredit(pack.price_cents, pack.credits) }} per credit
            </p>
        </div>

        <div class="mt-auto">
            <NavButton
                v-if="cta.kind === 'link'"
                :href="cta.href"
                :variant="pack.is_highlighted ? 'default' : 'outline'"
                class="w-full"
            >
                {{ cta.label }}
            </NavButton>
            <Button
                v-else-if="cta.kind === 'verify-email'"
                :variant="pack.is_highlighted ? 'default' : 'outline'"
                class="w-full"
                @click="warnUnverified"
            >
                {{ cta.label }}
            </Button>
            <Button
                v-else
                variant="outline"
                class="h-auto w-full py-2 whitespace-normal"
                disabled
            >
                {{ cta.label }}
            </Button>
        </div>
    </article>
</template>
