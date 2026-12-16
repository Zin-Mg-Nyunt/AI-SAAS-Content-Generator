<script setup lang="ts">
import { Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import { getInitials } from '@/composables/useInitials';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import { memberSince, validateName } from '@/lib/settings';
import type { User } from '@/types';
import { toast } from 'vue-sonner';
import GoogleUnlinkDialog from './GoogleUnlinkDialog.vue';
import SettingsCard from './SettingsCard.vue';

/**
 * Profile tab (HLD U6, design p6): editable name; the email changes in the Email
 * tab. Sign-in methods with Connect Google or Unlink Google (one Google account at
 * a time, D-041).
 */
const props = defineProps<{
    user: User;
    googleEmail: string | null;
    googleReauthenticated: boolean;
}>();

const emit = defineEmits<{
    openEmailTab: [];
}>();

const settings = useSettingsActions();
const navTarget = useNavTarget();
/** A full page visit: password confirmation first if needed, then Google. */
const connectGoogle = computed(() => navTarget('/settings/google/connect'));
const unlinkOpen = ref(false);

const savedName = ref(props.user.name);
const name = ref(props.user.name);
const error = ref<string>();
const isSaving = ref(false);

const changed = computed(() => name.value.trim() !== savedName.value);

function connect(): void {
    window.location.assign(toUrl(connectGoogle.value.href));
}

async function save(): Promise<void> {
    error.value = validateName(name.value).name;

    if (error.value) {
        return;
    }

    isSaving.value = true;

    const result = await settings.updateProfile(name.value.trim());

    isSaving.value = false;

    if (!result.ok) {
        error.value = result.errors?.name;

        if (result.message) {
            toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
        }

        return;
    }

    savedName.value = name.value.trim();

    if (result.message) {
        toast.success(result.message);
    }
}
</script>

<template>
    <SettingsCard
        title="Profile"
        description="Your name appears in your account only."
    >
        <div class="flex items-center gap-3">
            <Avatar class="size-11">
                <AvatarFallback
                    class="bg-accent text-sm font-semibold text-accent-foreground"
                >
                    {{ getInitials(savedName) }}
                </AvatarFallback>
            </Avatar>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ savedName }}</p>
                <p class="text-xs text-muted-foreground">
                    Member since {{ memberSince(user.created_at) }}
                </p>
            </div>
        </div>

        <form
            id="profile-form"
            class="flex flex-col gap-4"
            novalidate
            @submit.prevent="save"
        >
            <div class="flex max-w-md flex-col gap-1.5">
                <Label for="profile-name">Name</Label>
                <Input
                    id="profile-name"
                    v-model="name"
                    autocomplete="name"
                    :aria-invalid="error ? 'true' : undefined"
                    aria-describedby="profile-name-error"
                    @input="error = undefined"
                />
                <FieldError id="profile-name-error" :message="error" />
            </div>

            <div class="flex max-w-md flex-col gap-1.5">
                <Label for="profile-email">Email</Label>
                <Input
                    id="profile-email"
                    :model-value="user.email"
                    readonly
                    class="bg-muted/60 text-muted-foreground"
                    aria-describedby="profile-email-hint"
                />
                <p
                    id="profile-email-hint"
                    class="text-xs text-muted-foreground"
                >
                    Change it in the
                    <button
                        type="button"
                        class="rounded-sm font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="emit('openEmailTab')"
                    >
                        Email
                    </button>
                    tab.
                </p>
            </div>
        </form>

        <div class="flex flex-col gap-1.5">
            <p class="text-sm font-medium">Sign-in methods</p>
            <div class="flex flex-wrap gap-2">
                <Badge
                    v-if="user.has_password"
                    variant="secondary"
                    class="gap-1"
                >
                    <Lock class="size-3" aria-hidden="true" />
                    Password
                </Badge>
                <Badge
                    v-if="user.has_google"
                    variant="secondary"
                    class="max-w-full gap-1"
                >
                    <span class="font-semibold" aria-hidden="true">G</span>
                    <span class="truncate"
                        >Google{{
                            googleEmail ? ` · ${googleEmail}` : ''
                        }}</span
                    >
                </Badge>
                <Button
                    v-if="user.has_google"
                    variant="ghost"
                    size="sm"
                    class="h-6 px-2 text-xs"
                    @click="unlinkOpen = true"
                >
                    Unlink Google
                </Button>
                <Button
                    v-else
                    variant="outline"
                    size="sm"
                    class="h-6 px-2 text-xs"
                    :disabled="!connectGoogle.available"
                    @click="connect"
                >
                    <span class="font-semibold" aria-hidden="true">G</span>
                    Connect Google
                </Button>
            </div>
        </div>

        <template #footer>
            <Button
                variant="outline"
                :disabled="!changed || isSaving"
                @click="name = savedName"
            >
                Cancel
            </Button>
            <Button
                type="submit"
                form="profile-form"
                :disabled="!changed || isSaving"
            >
                <Spinner v-if="isSaving" class="size-4" />
                Save changes
            </Button>
        </template>
    </SettingsCard>

    <GoogleUnlinkDialog
        v-model:open="unlinkOpen"
        :user="user"
        :reauthenticated="googleReauthenticated"
    />
</template>
