<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import AppearanceTab from '@/components/settings/AppearanceTab.vue';
import DeleteAccountTab from '@/components/settings/DeleteAccountTab.vue';
import EmailTab from '@/components/settings/EmailTab.vue';
import PasswordTab from '@/components/settings/PasswordTab.vue';
import ProfileTab from '@/components/settings/ProfileTab.vue';
import SettingsNav from '@/components/settings/SettingsNav.vue';
import TwoFactorTab from '@/components/settings/TwoFactorTab.vue';
import { settingsTabUrl, visibleSettingsTabs } from '@/lib/settings';
import type { SettingsPageProps, SettingsTab } from '@/types';

/**
 * Settings (HLD A6 U6). Tabs switch without a reload; the preview keeps the tab
 * in `?tab=` (D-020, production scheme decided in Stage D).
 */
defineOptions({
    layout: { title: 'Settings' },
});

const props = defineProps<SettingsPageProps>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const tabs = computed(() => visibleSettingsTabs(user.value?.role === 'admin'));
const serverErrors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

function selectTab(tab: SettingsTab): void {
    if (tab === props.tab) {
        return;
    }

    router.push({
        url: settingsTabUrl(page.url, tab),
        props: (current) => ({ ...current, tab, errors: {} }),
    });
}
</script>

<template>
    <Head title="Settings" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
        <PageHeader
            title="Settings"
            description="Manage your profile, sign-in and appearance."
        />

        <div
            class="grid grid-cols-1 gap-4 md:grid-cols-[11rem_minmax(0,1fr)] md:gap-6"
        >
            <SettingsNav :tabs="tabs" :active="props.tab" @select="selectTab" />

            <div v-if="user" class="min-w-0">
                <ProfileTab
                    v-if="props.tab === 'profile'"
                    :user="user"
                    :google-email="props.googleEmail"
                    @open-email-tab="selectTab('email')"
                />
                <EmailTab
                    v-else-if="props.tab === 'email'"
                    :user="user"
                    :pending-email-change="props.pendingEmailChange"
                />
                <PasswordTab
                    v-else-if="props.tab === 'password'"
                    :user="user"
                    :server-errors="serverErrors"
                />
                <AppearanceTab
                    v-else-if="props.tab === 'appearance'"
                    :theme="props.theme"
                />
                <TwoFactorTab
                    v-else-if="props.tab === 'two-factor' && props.twoFactor"
                    :status="props.twoFactor"
                />
                <DeleteAccountTab
                    v-else-if="props.tab === 'delete-account'"
                    :user="user"
                    :account="props.account"
                />
            </div>
        </div>
    </div>
</template>
