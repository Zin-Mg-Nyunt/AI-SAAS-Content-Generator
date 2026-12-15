<script setup lang="ts">
import { ImageIcon, Upload } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import type { ImageKind } from '@/lib/adminSettings';
import { IMAGE_RULES, imageError } from '@/lib/adminSettings';

/** Logo or favicon: preview, Upload and Remove. Nothing is sent until Save. */
const props = defineProps<{
    kind: ImageKind;
    label: string;
    url: string | null;
}>();

const emit = defineEmits<{ change: [file: File | null] }>();

const input = ref<HTMLInputElement | null>(null);
const preview = ref(props.url);
const error = ref<string>();
let objectUrl: string | null = null;

function release(): void {
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
    }
}

function measure(
    url: string,
): Promise<{ width: number; height: number } | null> {
    return new Promise((resolve) => {
        const image = new Image();
        image.onload = () =>
            resolve({ width: image.naturalWidth, height: image.naturalHeight });
        image.onerror = () => resolve(null);
        image.src = url;
    });
}

async function pick(): Promise<void> {
    const file = input.value?.files?.[0];

    if (!file) {
        return;
    }

    const url = URL.createObjectURL(file);
    error.value = imageError(
        props.kind,
        file.type,
        await measure(url),
        file.size,
    );
    // The same file can be chosen again after a problem.
    input.value!.value = '';

    if (error.value) {
        URL.revokeObjectURL(url);

        return;
    }

    release();
    objectUrl = url;
    preview.value = url;
    emit('change', file);
}

function remove(): void {
    release();
    preview.value = null;
    error.value = undefined;
    emit('change', null);
}

onBeforeUnmount(release);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5">
        <span class="text-sm font-medium">{{ label }}</span>
        <div class="flex items-center gap-3">
            <span
                class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-muted"
            >
                <img
                    v-if="preview"
                    :src="preview"
                    :alt="`${label} preview`"
                    class="size-full object-contain"
                />
                <ImageIcon
                    v-else
                    class="size-5 text-muted-foreground"
                    aria-hidden="true"
                />
            </span>
            <div class="flex min-w-0 flex-col gap-1">
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :aria-label="`Upload ${label.toLowerCase()}`"
                        @click="input?.click()"
                    >
                        <Upload class="size-4" />Upload
                    </Button>
                    <Button
                        v-if="preview"
                        type="button"
                        variant="ghost"
                        size="sm"
                        :aria-label="`Remove ${label.toLowerCase()}`"
                        @click="remove"
                    >
                        Remove
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ IMAGE_RULES[kind].hint }}
                </p>
            </div>
        </div>
        <input
            ref="input"
            type="file"
            class="hidden"
            :accept="IMAGE_RULES[kind].accept"
            @change="pick"
        />
        <FieldError :id="`${kind}-error`" :message="error" />
    </div>
</template>
