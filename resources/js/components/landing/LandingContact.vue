<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { AlertCircle, Mail, Send } from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import LandingSection from '@/components/landing/LandingSection.vue';
import LandingSectionHeader from '@/components/landing/LandingSectionHeader.vue';
import SocialLinks from '@/components/landing/SocialLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useContactActions } from '@/composables/actions/contact';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { ContactErrors, ContactFields } from '@/lib/contact';
import { CONTACT_LIMITS, validateContact } from '@/lib/contact';
import type { PublicSiteSettings } from '@/types';

/**
 * Contact (HLD A4.2 §8, B5.6): contact details from settings on the left, the form
 * on the right. Guests can send; signed-in visitors get name and email prefilled.
 */
const props = defineProps<{
    settings: PublicSiteSettings;
}>();

const page = usePage();
const contact = useContactActions();

function initialFields(): ContactFields {
    const user = page.props.auth.user;

    return {
        name: user?.name ?? '',
        email: user?.email ?? '',
        subject: '',
        message: '',
    };
}

const fields = reactive<ContactFields>(initialFields());
const errors = ref<ContactErrors>({});
const honeypot = ref('');
const startedAt = ref(Date.now());
const isSending = ref(false);
const formRef = ref<HTMLFormElement | null>(null);

const hasContactInfo = computed(
    () =>
        Boolean(props.settings.support_email) ||
        Object.values(props.settings.social_links).some(Boolean),
);

const fieldOrder: (keyof ContactFields)[] = [
    'name',
    'email',
    'subject',
    'message',
];

async function focusFirstError(): Promise<void> {
    await nextTick();

    const first = fieldOrder.find((field) => errors.value[field]);

    if (first) {
        formRef.value?.querySelector<HTMLElement>(`#contact-${first}`)?.focus();
    }
}

async function submit(): Promise<void> {
    errors.value = validateContact(fields);

    if (Object.keys(errors.value).length > 0) {
        await focusFirstError();

        return;
    }

    isSending.value = true;

    const result = await contact.send({
        name: fields.name.trim(),
        email: fields.email.trim(),
        subject: fields.subject.trim(),
        message: fields.message.trim(),
        website: honeypot.value,
        started_at: startedAt.value,
    });

    isSending.value = false;

    if (result.ok) {
        toast.success(result.message);
        Object.assign(fields, initialFields());
        honeypot.value = '';
        startedAt.value = Date.now();
        errors.value = {};

        return;
    }

    if (result.errors) {
        errors.value = result.errors as ContactErrors;
        await focusFirstError();
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}

function clearError(field: keyof ContactFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}
</script>

<template>
    <LandingSection id="contact">
        <LandingSectionHeader
            title-id="contact-title"
            eyebrow="Contact us"
            title="Questions? We read every message."
        />

        <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
            <aside v-if="hasContactInfo" class="flex flex-col gap-5">
                <div
                    v-if="settings.support_email"
                    class="rounded-lg border border-border bg-card p-5 shadow-sm"
                >
                    <p
                        class="flex items-center gap-2 text-[13px] text-muted-foreground"
                    >
                        <Mail class="size-4" aria-hidden="true" />
                        Support email
                    </p>
                    <a
                        :href="`mailto:${settings.support_email}`"
                        class="mt-1 block font-semibold break-all text-link hover:underline"
                    >
                        {{ settings.support_email }}
                    </a>
                    <p class="mt-1 text-xs text-subtle-foreground">
                        We usually reply within 1–2 business days.
                    </p>
                </div>

                <div v-if="Object.values(settings.social_links).some(Boolean)">
                    <p class="mb-2 text-[13px] text-muted-foreground">
                        Follow us
                    </p>
                    <SocialLinks :links="settings.social_links" />
                </div>
            </aside>

            <form
                ref="formRef"
                class="flex flex-col gap-4 rounded-lg border border-border bg-card p-5 shadow-sm sm:p-6"
                :class="hasContactInfo ? '' : 'lg:col-span-2'"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <Label for="contact-name">Name</Label>
                        <Input
                            id="contact-name"
                            v-model="fields.name"
                            autocomplete="name"
                            placeholder="Your name"
                            :maxlength="CONTACT_LIMITS.name.max"
                            :aria-invalid="errors.name ? 'true' : undefined"
                            aria-describedby="contact-name-error"
                            @input="clearError('name')"
                        />
                        <p
                            v-if="errors.name"
                            id="contact-name-error"
                            class="flex items-center gap-1 text-[12.5px] text-danger"
                        >
                            <AlertCircle
                                class="size-3.5"
                                aria-hidden="true"
                            />{{ errors.name }}
                        </p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="contact-email">Email</Label>
                        <Input
                            id="contact-email"
                            v-model="fields.email"
                            type="email"
                            autocomplete="email"
                            placeholder="you@company.com"
                            :maxlength="CONTACT_LIMITS.email.max"
                            :aria-invalid="errors.email ? 'true' : undefined"
                            aria-describedby="contact-email-error"
                            @input="clearError('email')"
                        />
                        <p
                            v-if="errors.email"
                            id="contact-email-error"
                            class="flex items-center gap-1 text-[12.5px] text-danger"
                        >
                            <AlertCircle
                                class="size-3.5"
                                aria-hidden="true"
                            />{{ errors.email }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <Label for="contact-subject">Subject</Label>
                    <Input
                        id="contact-subject"
                        v-model="fields.subject"
                        placeholder="What is this about?"
                        :maxlength="CONTACT_LIMITS.subject.max"
                        :aria-invalid="errors.subject ? 'true' : undefined"
                        aria-describedby="contact-subject-error"
                        @input="clearError('subject')"
                    />
                    <p
                        v-if="errors.subject"
                        id="contact-subject-error"
                        class="flex items-center gap-1 text-[12.5px] text-danger"
                    >
                        <AlertCircle class="size-3.5" aria-hidden="true" />{{
                            errors.subject
                        }}
                    </p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between">
                        <Label for="contact-message">Message</Label>
                        <span
                            class="text-xs text-subtle-foreground tabular-nums"
                        >
                            {{ fields.message.length.toLocaleString('en-US') }}
                            /
                            {{
                                CONTACT_LIMITS.message.max.toLocaleString(
                                    'en-US',
                                )
                            }}
                        </span>
                    </div>
                    <textarea
                        id="contact-message"
                        v-model="fields.message"
                        rows="5"
                        placeholder="Tell us how we can help"
                        :maxlength="CONTACT_LIMITS.message.max"
                        :aria-invalid="errors.message ? 'true' : undefined"
                        aria-describedby="contact-message-error"
                        class="min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2.5 text-sm leading-[22px] shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20"
                        @input="clearError('message')"
                    />
                    <p
                        v-if="errors.message"
                        id="contact-message-error"
                        class="flex items-center gap-1 text-[12.5px] text-danger"
                    >
                        <AlertCircle class="size-3.5" aria-hidden="true" />{{
                            errors.message
                        }}
                    </p>
                </div>

                <!-- Honeypot (HLD A4.2 §8): hidden from people and assistive technology. -->
                <div
                    class="absolute -left-[9999px] h-px w-px overflow-hidden"
                    aria-hidden="true"
                >
                    <label for="contact-website">Website</label>
                    <input
                        id="contact-website"
                        v-model="honeypot"
                        type="text"
                        name="website"
                        tabindex="-1"
                        autocomplete="off"
                    />
                </div>

                <div
                    class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-xs text-subtle-foreground">
                        Protected against spam. We never share your details.
                    </p>
                    <Button
                        type="submit"
                        :disabled="isSending"
                        class="sm:min-w-36"
                    >
                        <Spinner v-if="isSending" class="size-4" />
                        <Send v-else class="size-4" />
                        {{ isSending ? 'Sending…' : 'Send message' }}
                    </Button>
                </div>
            </form>
        </div>
    </LandingSection>
</template>
