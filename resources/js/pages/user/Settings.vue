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
import { isAdminRole } from '@/lib/adminUsers';
import { settingsTabUrl, visibleSettingsTabs } from '@/lib/settings';
import type { SettingsPageProps, SettingsTab } from '@/types';

/**
 * Settings (HLD A6 U6) at `/settings?tab=<name>`. Tabs switch without a reload and
 * keep the tab in the URL. The server decides which tabs exist for the account
 * (Two-Factor for the superadmin only, no Delete Account for a superadmin) and
 * checks every change again.
 */
defineOptions({
    layout: { title: 'Settings' },
});

const props = defineProps<SettingsPageProps>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const tabs = computed(() =>
    visibleSettingsTabs(isAdminRole(user.value?.role ?? 'user')),
);
/** A tab the account doesn't have shows Profile instead. */
const activeTab = computed<SettingsTab>(() =>
    tabs.value.some((tab) => tab.id === props.tab) ? props.tab : 'profile',
);
const serverErrors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

function selectTab(tab: SettingsTab): void {
    if (tab === activeTab.value) {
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
            <SettingsNav :tabs="tabs" :active="activeTab" @select="selectTab" />

            <div v-if="user" class="min-w-0">
                <ProfileTab
                    v-if="activeTab === 'profile'"
                    :user="user"
                    :google-email="props.googleEmail"
                    :google-reauthenticated="props.googleReauthenticated"
                    @open-email-tab="selectTab('email')"
                />
                <EmailTab
                    v-else-if="activeTab === 'email'"
                    :user="user"
                    :pending-email-change="props.pendingEmailChange"
                    :server-errors="serverErrors"
                />
                <PasswordTab
                    v-else-if="activeTab === 'password'"
                    :user="user"
                    :server-errors="serverErrors"
                />
                <AppearanceTab
                    v-else-if="activeTab === 'appearance'"
                    :theme="props.theme"
                />
                <TwoFactorTab
                    v-else-if="activeTab === 'two-factor' && props.twoFactor"
                    :status="props.twoFactor"
                />
                <DeleteAccountTab
                    v-else-if="activeTab === 'delete-account'"
                    :user="user"
                    :account="props.account"
                />
            </div>
        </div>
    </div>
</template>
