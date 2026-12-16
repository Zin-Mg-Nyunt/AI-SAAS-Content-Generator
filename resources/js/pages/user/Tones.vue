<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PageHeader from '@/components/PageHeader.vue';
import DeleteToneDialog from '@/components/tones/DeleteToneDialog.vue';
import MyTonesList from '@/components/tones/MyTonesList.vue';
import SystemToneCards from '@/components/tones/SystemToneCards.vue';
import ToneFormDialog from '@/components/tones/ToneFormDialog.vue';
import { useToneActions } from '@/composables/actions/tones';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { ToneFields } from '@/lib/tones';
import { canCreateTone } from '@/lib/tones';
import type { CustomTone, TonesPageProps } from '@/types';

/**
 * My Tones (HLD A6 U4): system tones, the user's tones, and the Create / Edit /
 * Delete dialogs. After a successful action the server's fresh `customTones`
 * replace the list; the local preview, which stores nothing, updates it in place.
 */
defineOptions({
    layout: { title: 'My Tones' },
});

const props = defineProps<TonesPageProps>();

const toneActions = useToneActions();

const tones = ref<CustomTone[]>([...props.customTones]);
watch(
    () => props.customTones,
    (value) => {
        tones.value = [...value];
    },
);

const formOpen = ref(false);
const editing = ref<CustomTone | null>(null);
const saving = ref(false);
const serverErrors = ref<Partial<Record<keyof ToneFields, string>>>();

const deleting = ref<CustomTone | null>(null);
const isDeleting = ref(false);

function openCreate(): void {
    if (!canCreateTone(tones.value.length, props.limits.maxTones)) {
        return;
    }

    editing.value = null;
    serverErrors.value = undefined;
    formOpen.value = true;
}

function openEdit(tone: CustomTone): void {
    editing.value = tone;
    serverErrors.value = undefined;
    formOpen.value = true;
}

/** An empty message means the server's own toast already said it. */
function showError(message: string): void {
    if (message !== '') {
        toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

function showSuccess(message: string): void {
    if (message !== '') {
        toast.success(message);
    }
}

async function save(fields: ToneFields): Promise<void> {
    saving.value = true;

    const current = editing.value;
    const before = props.customTones;
    const result = current
        ? await toneActions.update(current.id, fields)
        : await toneActions.create(fields);

    saving.value = false;

    if (!result.ok) {
        serverErrors.value = result.errors as typeof serverErrors.value;
        showError(result.message);

        return;
    }

    const saved: CustomTone = {
        id: current?.id ?? -Date.now(),
        name: fields.name,
        sample_content: fields.sample_content,
        description: fields.description === '' ? null : fields.description,
        updated_at: new Date().toISOString(),
    };

    // A fresh list from the server is the truth; only the preview has none.
    if (props.customTones === before) {
        tones.value = [
            saved,
            ...tones.value.filter((tone) => tone.id !== saved.id),
        ];
    }

    formOpen.value = false;
    showSuccess(result.message);
}

async function confirmDelete(): Promise<void> {
    const tone = deleting.value;

    if (!tone) {
        return;
    }

    isDeleting.value = true;

    const result = await toneActions.remove(tone.id);

    isDeleting.value = false;

    if (!result.ok) {
        showError(result.message);

        return;
    }

    tones.value = tones.value.filter((item) => item.id !== tone.id);
    deleting.value = null;
    showSuccess(result.message);
}
</script>

<template>
    <Head title="My Tones" />

    <PageHeader
        title="Tones"
        description="Pick a system tone, or teach your own with a sample of your writing. Tones work with every template."
    />

    <SystemToneCards :tones="props.systemTones" />

    <MyTonesList
        :tones="tones"
        :max-tones="props.limits.maxTones"
        @create="openCreate"
        @edit="openEdit"
        @delete="(tone) => (deleting = tone)"
    />

    <ToneFormDialog
        v-model:open="formOpen"
        :tone="editing"
        :limits="props.limits"
        :saving="saving"
        :server-errors="serverErrors"
        @submit="save"
    />

    <DeleteToneDialog
        :tone="deleting"
        :deleting="isDeleting"
        @close="deleting = null"
        @confirm="confirmDelete"
    />
</template>
