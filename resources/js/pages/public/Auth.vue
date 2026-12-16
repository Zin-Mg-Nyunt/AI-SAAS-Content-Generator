<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AuthBrandPanel from '@/components/auth/AuthBrandPanel.vue';
import ForgotPasswordForm from '@/components/auth/ForgotPasswordForm.vue';
import GoogleLinkForm from '@/components/auth/GoogleLinkForm.vue';
import LoginForm from '@/components/auth/LoginForm.vue';
import RegisterForm from '@/components/auth/RegisterForm.vue';
import RegistrationClosed from '@/components/auth/RegistrationClosed.vue';
import TwoFactorChallenge from '@/components/auth/TwoFactorChallenge.vue';
import TwoFactorSetup from '@/components/auth/TwoFactorSetup.vue';
import ResetPasswordForm from '@/components/auth/ResetPasswordForm.vue';
import VerificationExpired from '@/components/auth/VerificationExpired.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { toast } from 'vue-sonner';
import { useTwoFactorActions } from '@/composables/actions/twoFactor';
import type { AuthHeading } from '@/lib/auth';
import { authHeading, authModeUrl } from '@/lib/auth';
import type { AuthMode, AuthPageProps } from '@/types';

/**
 * Authentication (HLD A5, A3 P2–P2e): one public page with modes switched by
 * `?mode=`. Switching is a client-side visit (no server request) that updates the
 * URL, so the back button and shared links work. Built: login and register (A2.2),
 * forgot, reset, verification-expired and Google link (A2.3), admin 2FA (A2.4).
 */
const props = defineProps<AuthPageProps>();

const page = usePage();

/** A form can replace the heading for a follow-up step (e.g. "Check your inbox"). */
const headingOverride = ref<AuthHeading | null>(null);

watch(
    () => props.mode,
    () => (headingOverride.value = null),
);

const heading = computed(
    () =>
        headingOverride.value ??
        authHeading(props.mode, {
            signupBonus: props.settings.signup_bonus,
            email: props.email,
            resetLinkExpired: props.resetLinkExpired,
        }),
);

const showTabs = computed(
    () => props.mode === 'login' || props.mode === 'register',
);

/** Validation errors from the server (Inertia's shared `errors` prop). */
const serverErrors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

/** Sign-ups are refused while registration is off or maintenance is on (HLD G-20). */
const registrationOpen = computed(
    () =>
        props.settings.registration_enabled &&
        !props.settings.maintenance.enabled,
);

const twoFactorActions = useTwoFactorActions();

/** Admins can leave the 2FA step by logging out (HLD A5). */
async function logout(): Promise<void> {
    const result = await twoFactorActions.logout();

    if (result.ok) {
        toast.success(result.message);
    } else {
        toast.error(result.message);
    }
}

/** Leaving the 2FA setup goes back to Settings; nothing was changed (D-040). */
async function cancelSetup(): Promise<void> {
    const result = await twoFactorActions.cancelSetup();

    if (result.message) {
        toast.info(result.message);
    }
}

function switchMode(mode: AuthMode): void {
    if (mode === props.mode) {
        return;
    }

    router.push({
        url: authModeUrl(page.url, mode),
        props: (current) => ({ ...current, mode, notice: null, errors: {} }),
        preserveScroll: true,
        preserveState: false,
    });
}
</script>

<template>
    <Head :title="heading.title" />

    <div class="flex min-h-svh flex-col">
        <MaintenanceBanner
            v-if="settings.maintenance.enabled"
            :message="settings.maintenance.message"
        />

        <div class="grid flex-1 lg:grid-cols-2">
            <AuthBrandPanel
                :site-name="settings.site_name"
                :signup-bonus="settings.signup_bonus"
            />

            <main
                class="flex flex-col items-center justify-center bg-background px-4 py-10 sm:px-6"
            >
                <Link
                    href="/"
                    class="mb-8 flex items-center gap-1 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:hidden"
                >
                    <AppLogo :name="settings.site_name" tone="brand" />
                </Link>

                <div
                    class="w-full max-w-105 rounded-xl border border-border bg-card p-6 shadow-sm sm:p-8"
                >
                    <header class="mb-6 flex flex-col gap-1">
                        <div
                            v-if="heading.eyebrow"
                            class="mb-2 flex items-center justify-between gap-2"
                        >
                            <span
                                class="rounded-full border border-border px-2 py-0.5 text-xs font-medium text-muted-foreground"
                            >
                                {{ heading.eyebrow.badge }}
                            </span>
                            <span class="text-xs text-subtle-foreground">{{
                                heading.eyebrow.step
                            }}</span>
                        </div>
                        <h1 class="text-xl font-semibold tracking-tight">
                            {{ heading.title }}
                        </h1>
                        <p
                            v-if="heading.subtitle"
                            class="text-sm text-muted-foreground"
                        >
                            {{ heading.subtitle }}
                        </p>
                    </header>

                    <div
                        v-if="showTabs"
                        class="mb-6 grid grid-cols-2 rounded-lg bg-muted p-1 text-sm font-medium"
                        role="tablist"
                        aria-label="Log in or register"
                    >
                        <button
                            v-for="tab in [
                                { mode: 'login' as const, label: 'Log in' },
                                {
                                    mode: 'register' as const,
                                    label: 'Register',
                                },
                            ]"
                            :key="tab.mode"
                            type="button"
                            role="tab"
                            :aria-selected="mode === tab.mode"
                            class="h-8 rounded-md transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                mode === tab.mode
                                    ? 'bg-card text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="switchMode(tab.mode)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <LoginForm
                        v-if="mode === 'login'"
                        :server-errors="serverErrors"
                        :notice="notice"
                        :support-email="settings.support_email"
                        :intended="intended"
                        @switch-mode="switchMode"
                    />
                    <template v-else-if="mode === 'register'">
                        <RegisterForm
                            v-if="registrationOpen"
                            :server-errors="serverErrors"
                            :site-name="settings.site_name"
                            :intended="intended"
                            @switch-mode="switchMode"
                        />
                        <RegistrationClosed
                            v-else
                            @go-to-login="switchMode('login')"
                        />
                    </template>
                    <ForgotPasswordForm
                        v-else-if="mode === 'forgot'"
                        @switch-mode="switchMode"
                        @heading="(value) => (headingOverride = value)"
                    />
                    <ResetPasswordForm
                        v-else-if="mode === 'reset'"
                        :token="resetToken"
                        :email="email"
                        :link-expired="resetLinkExpired"
                        @switch-mode="switchMode"
                    />
                    <VerificationExpired
                        v-else-if="mode === 'verification-expired'"
                        :email="email"
                        @switch-mode="switchMode"
                    />
                    <GoogleLinkForm
                        v-else-if="mode === 'google-link'"
                        :email="email"
                        @switch-mode="switchMode"
                    />
                    <TwoFactorSetup
                        v-else-if="mode === 'two-factor-setup' && twoFactor"
                        :qr-svg="twoFactor.qrSvg"
                        :secret="twoFactor.secret"
                        :site-name="settings.site_name"
                        @heading="(value) => (headingOverride = value)"
                        @cancel="cancelSetup"
                    />
                    <TwoFactorChallenge
                        v-else-if="mode === 'two-factor'"
                        @heading="(value) => (headingOverride = value)"
                        @logout="logout"
                    />
                </div>
            </main>
        </div>
    </div>
</template>
