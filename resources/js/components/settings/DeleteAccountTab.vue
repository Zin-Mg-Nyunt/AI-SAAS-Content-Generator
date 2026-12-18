<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { creditsLabel } from '@/lib/settings';
import type { AccountDeletionInfo, User } from '@/types';
import DeleteAccountDialog from './DeleteAccountDialog.vue';
import SettingsCard from './SettingsCard.vue';

/**
 * Delete Account tab (HLD U6, B1.4, F-Q3, design p12). Never shown to a superadmin
 * (D-039). Unverified users may delete too (HLD A2, D-079).
 */
defineProps<{
    user: User;
    account: AccountDeletionInfo;
}>();

const open = ref(false);
</script>

<template>
    <SettingsCard
        title="Delete account"
        description="Permanent. This can't be undone."
        class="border-danger/30"
    >
        <ul
            class="flex list-disc flex-col gap-1.5 pl-5 text-sm text-muted-foreground"
        >
            <li>Your content, custom tones and sign-in methods are deleted.</li>
            <li>
                All {{ creditsLabel(account.credits) }} remaining are
                permanently lost, including purchased credits. Unused credits
                are not refunded.
            </li>
            <li>
                Payment and credit records are kept for accounting, without your
                name or email.
            </li>
        </ul>

        <template #footer>
            <Button variant="destructive" @click="open = true"
                >Delete my account</Button
            >
        </template>
    </SettingsCard>

    <DeleteAccountDialog v-model:open="open" :user="user" :account="account" />
</template>
