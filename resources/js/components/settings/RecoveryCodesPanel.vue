<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Check, Copy, Download } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { downloadTextFile } from '@/lib/download';
import { recoveryCodesText } from '@/lib/twoFactor';

/** New recovery codes, shown once (HLD A5, G-22). Kept in memory only. */
const props = defineProps<{
    codes: string[];
}>();

const emit = defineEmits<{
    done: [];
}>();

const page = usePage();
const { copy } = useClipboard();
const copied = ref(false);

async function copyCodes(): Promise<void> {
    await copy(props.codes.join('\n'));
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

function download(): void {
    downloadTextFile(
        `${page.props.name.toLowerCase().replace(/\s+/g, '-')}-recovery-codes.txt`,
        recoveryCodesText(page.props.name, props.codes),
    );
}
</script>

<template>
    <div
        class="flex flex-col gap-3 rounded-md border border-border bg-muted/40 p-4"
    >
        <p class="text-sm font-semibold">Your new recovery codes</p>
        <p class="text-[13px] text-muted-foreground">
            Save them somewhere safe. Each works once, and they won't be shown
            again.
        </p>
        <ul
            class="grid grid-cols-2 gap-2 rounded-lg bg-muted p-3 font-mono text-sm"
            aria-label="Recovery codes"
        >
            <li v-for="code in codes" :key="code" class="px-2 py-1">
                {{ code }}
            </li>
        </ul>
        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="copyCodes"
            >
                <Check v-if="copied" class="size-4" />
                <Copy v-else class="size-4" />
                {{ copied ? 'Copied' : 'Copy' }}
            </Button>
            <Button type="button" variant="outline" size="sm" @click="download">
                <Download class="size-4" />
                Download TXT
            </Button>
            <Button
                type="button"
                size="sm"
                class="ml-auto"
                @click="emit('done')"
            >
                Done
            </Button>
        </div>
    </div>
</template>
