<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AuthBrandPanel from '@/components/auth/AuthBrandPanel.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { authHeading, authModeUrl } from '@/lib/auth';
import type { AuthMode, AuthPageProps } from '@/types';

/**
 * Authentication (HLD A5, A3 P2–P2e): one public page with modes switched by
 * `?mode=`. Switching is a client-side visit (no server request) that updates the
 * URL, so the back button and shared links work. A2.1 frame — forms follow in A2.2–A2.4.
 */
const props = defineProps<AuthPageProps>();

const page = usePage();

const heading = computed(() =>
    authHeading(props.mode, {
        signupBonus: props.settings.signup_bonus,
        email: props.email,
    }),
);

const showTabs = computed(
    () => props.mode === 'login' || props.mode === 'register',
);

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

                    <p class="text-sm text-muted-foreground">
                        Mode <code>{{ mode }}</code> — form arrives in
                        A2.2–A2.4.
                    </p>
                </div>
            </main>
        </div>
    </div>
</template>
