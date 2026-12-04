<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ImageField from '@/components/admin/ImageField.vue';
import FieldError from '@/components/FieldError.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminSettingsActions } from '@/composables/actions/adminSettings';
import { useSettingsForm } from '@/composables/useSettingsForm';
import type { GeneralFields, ImageKind } from '@/lib/adminSettings';
import {
    DESCRIPTION_MAX,
    SOCIAL_PLATFORMS,
    validateGeneral,
} from '@/lib/adminSettings';
import type { GeneralSettings } from '@/types';

const props = defineProps<{ general: GeneralSettings }>();
const emit = defineEmits<{ dirty: [value: boolean] }>();

/** Bound, not static: a literal // here breaks the template type check. */
const URL_PLACEHOLDER = 'https://';

const actions = useAdminSettingsActions();
const images = ref<Partial<Record<ImageKind, File | null>>>({});
/** Bumped on discard so the image fields start again from the stored files. */
const resetKey = ref(0);
const imagesChanged = computed(() => Object.keys(images.value).length > 0);

const form = useSettingsForm<GeneralFields>({
    initial: {
        site_name: props.general.site_name,
        description: props.general.description,
        support_email: props.general.support_email ?? '',
        social: Object.fromEntries(
            SOCIAL_PLATFORMS.map(({ value }) => [
                value,
                props.general.social_links[value] ?? '',
            ]),
        ) as GeneralFields['social'],
    },
    validate: validateGeneral,
    save: (fields) => actions.saveGeneral(fields, images.value),
    onDirty: () => {},
});
const { fields, errors, saving } = form;
const dirty = computed(() => form.dirty.value || imagesChanged.value);

watch(dirty, (value) => emit('dirty', value), { flush: 'sync' });

function setImage(kind: ImageKind, file: File | null): void {
    images.value = { ...images.value, [kind]: file };
}

async function submit(): Promise<void> {
    if (await form.submit()) {
        images.value = {};
    }
}

function discard(): void {
    form.discard();
    images.value = {};
    resetKey.value++;
}
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <SettingsCard
            title="General"
            description="Shown on the public site and in page titles."
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <Label for="site-name">Website name</Label>
                    <Input
                        id="site-name"
                        v-model="fields.site_name"
                        :aria-invalid="Boolean(errors.site_name)"
                        aria-describedby="site-name-error"
                    />
                    <FieldError
                        id="site-name-error"
                        :message="errors.site_name"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="support-email">Support email</Label>
                    <Input
                        id="support-email"
                        v-model="fields.support_email"
                        type="email"
                        :aria-invalid="Boolean(errors.support_email)"
                        aria-describedby="support-email-error"
                    />
                    <p class="text-xs text-muted-foreground">
                        Shown in Contact and the footer.
                    </p>
                    <FieldError
                        id="support-email-error"
                        :message="errors.support_email"
                    />
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex justify-between gap-2">
                    <Label for="site-description">Website description</Label>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ fields.description.length }} / {{ DESCRIPTION_MAX }}
                    </span>
                </div>
                <textarea
                    id="site-description"
                    v-model="fields.description"
                    rows="3"
                    class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    :aria-invalid="Boolean(errors.description)"
                    aria-describedby="site-description-error"
                />
                <p class="text-xs text-muted-foreground">
                    Used in the footer and page meta description.
                </p>
                <FieldError
                    id="site-description-error"
                    :message="errors.description"
                />
            </div>

            <div :key="resetKey" class="grid gap-4 sm:grid-cols-2">
                <ImageField
                    kind="logo"
                    label="Logo"
                    :url="general.logo_url"
                    @change="(file) => setImage('logo', file)"
                />
                <ImageField
                    kind="favicon"
                    label="Favicon"
                    :url="general.favicon_url"
                    @change="(file) => setImage('favicon', file)"
                />
            </div>

            <fieldset class="flex min-w-0 flex-col gap-2">
                <legend class="mb-2 text-sm font-medium">
                    Social links
                    <span class="font-normal text-muted-foreground">
                        (optional · empty links are hidden on the site)
                    </span>
                </legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div
                        v-for="platform in SOCIAL_PLATFORMS"
                        :key="platform.value"
                        class="flex min-w-0 flex-col gap-1.5"
                    >
                        <Label :for="`social-${platform.value}`">
                            {{ platform.label }}
                        </Label>
                        <Input
                            :id="`social-${platform.value}`"
                            v-model="fields.social[platform.value]"
                            type="url"
                            :placeholder="URL_PLACEHOLDER"
                            :aria-invalid="Boolean(errors[platform.value])"
                            :aria-describedby="`social-${platform.value}-error`"
                        />
                        <FieldError
                            :id="`social-${platform.value}-error`"
                            :message="errors[platform.value]"
                        />
                    </div>
                </div>
            </fieldset>

            <template #footer>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!dirty || saving"
                    @click="discard"
                >
                    Discard
                </Button>
                <Button type="submit" :disabled="!dirty || saving">
                    Save General
                </Button>
            </template>
        </SettingsCard>
    </form>
</template>
