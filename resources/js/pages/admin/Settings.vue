<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import SettingsCredits from '@/components/admin/SettingsCredits.vue';
import SettingsEmail from '@/components/admin/SettingsEmail.vue';
import SettingsGeneral from '@/components/admin/SettingsGeneral.vue';
import SettingsMaintenance from '@/components/admin/SettingsMaintenance.vue';
import SettingsRegistration from '@/components/admin/SettingsRegistration.vue';
import PageHeader from '@/components/PageHeader.vue';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import type { AdminSettingsPageProps, AdminSettingsTab } from '@/types';

/** System settings (HLD A7 row 9, B5.7). Each tab saves on its own. */
defineOptions({
    layout: { title: 'Settings' },
});

const props = defineProps<AdminSettingsPageProps>();

const TABS: { value: AdminSettingsTab; label: string }[] = [
    { value: 'general', label: 'General' },
    { value: 'registration', label: 'Registration' },
    { value: 'credits', label: 'Credits' },
    { value: 'email', label: 'Email' },
    { value: 'maintenance', label: 'Maintenance' },
];

const dirty = ref(false);
const unsaved = useUnsavedChanges(dirty);

function showTab(tab: AdminSettingsTab): void {
    if (tab === props.tab) {
        return;
    }

    router.get(window.location.pathname, tab === 'general' ? {} : { tab }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const setDirty = (value: boolean) => (dirty.value = value);
</script>

<template>
    <Head title="Settings" />

    <PageHeader
        title="System settings"
        description="Changes apply to future operations only and are audited. No code change or rebuild needed."
    />

    <nav
        aria-label="Sections"
        class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
    >
        <button
            v-for="item in TABS"
            :key="item.value"
            type="button"
            class="-mb-px shrink-0 border-b-2 px-3 py-2 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            :class="
                tab === item.value
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="tab === item.value ? 'page' : undefined"
            @click="showTab(item.value)"
        >
            {{ item.label }}
        </button>
    </nav>

    <div class="w-full max-w-4xl min-w-0">
        <SettingsGeneral
            v-if="tab === 'general'"
            :general="settings.general"
            @dirty="setDirty"
        />
        <SettingsRegistration
            v-else-if="tab === 'registration'"
            :enabled="settings.registration.enabled"
            @dirty="setDirty"
        />
        <SettingsCredits
            v-else-if="tab === 'credits'"
            :credits="settings.credits"
            @dirty="setDirty"
        />
        <SettingsEmail
            v-else-if="tab === 'email'"
            :email="settings.email"
            :recipient="test_recipient"
            @dirty="setDirty"
        />
        <SettingsMaintenance
            v-else
            :maintenance="settings.maintenance"
            @dirty="setDirty"
        />
    </div>

    <UnsavedChangesDialog
        :unsaved="unsaved"
        subject="Your changes on this tab"
    />
</template>
