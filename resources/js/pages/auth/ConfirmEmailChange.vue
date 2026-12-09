<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import type { ConfirmEmailChangePageProps } from '@/types/pages/settings';

defineOptions({
    layout: {
        title: 'Confirm your new email',
        description:
            'Opening this link changes nothing. Press the button to confirm.',
    },
});

defineProps<ConfirmEmailChangePageProps>();

// The token is in this page's URL; posting back to it keeps it out of the props and the HTML.
const page = usePage();
</script>

<template>
    <Head title="Confirm your new email" />

    <div v-if="valid" class="space-y-6">
        <p class="text-center text-sm">
            Use
            <strong class="font-medium break-all">{{ newEmail }}</strong>
            as the email address of your account?
        </p>

        <Form :action="page.url" method="post" v-slot="{ processing }">
            <Button
                class="w-full"
                :disabled="processing"
                data-test="confirm-email-change-button"
            >
                <Spinner v-if="processing" />
                Confirm new email
            </Button>
        </Form>

        <p class="text-center text-sm text-muted-foreground">
            If you did not ask for this, close this page. Nothing changes.
        </p>
    </div>

    <div v-else class="space-y-6 text-center">
        <p class="text-sm" data-test="email-change-invalid">{{ message }}</p>
        <TextLink :href="login()">Back to log in</TextLink>
    </div>
</template>
