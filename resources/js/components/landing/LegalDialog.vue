<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import MarkdownIt from 'markdown-it';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import privacyMarkdown from '@/content/legal/privacy.md?raw';
import termsMarkdown from '@/content/legal/terms.md?raw';

/**
 * Terms of Service / Privacy Policy dialog (HLD A3 P1a/P1b, A4.2 §9). The text is
 * static Markdown in resources/js/content/legal (our own files, not user input), with
 * development placeholders until the owner supplies reviewed text (G-34, G-8).
 */
const props = defineProps<{
    document: 'terms' | 'privacy' | null;
    siteName: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const markdown = new MarkdownIt({ html: false, linkify: true });

const documents = {
    terms: { title: 'Terms of Service', source: termsMarkdown },
    privacy: { title: 'Privacy Policy', source: privacyMarkdown },
} as const;

const current = computed(() =>
    props.document ? documents[props.document] : null,
);
const html = computed(() =>
    current.value
        ? markdown.render(
              current.value.source.replaceAll('{site}', props.siteName),
          )
        : '',
);
</script>

<template>
    <Dialog
        :open="document !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <DialogContent class="flex max-h-[85vh] flex-col gap-0 p-0 sm:max-w-xl">
            <DialogHeader class="border-b border-border px-6 pt-6 pb-4">
                <DialogTitle>{{ current?.title }}</DialogTitle>
                <DialogDescription>
                    Last updated [date — supplied before launch]
                </DialogDescription>
            </DialogHeader>

            <div class="flex-1 overflow-y-auto px-6 py-4">
                <p
                    class="mb-4 flex items-start gap-2 rounded-md bg-warning-soft px-3 py-2 text-[13px] text-warning"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    Placeholder legal text for development. Final text is
                    supplied and reviewed by the owner before launch.
                </p>
                <!-- eslint-disable-next-line vue/no-v-html -- static Markdown from our own repository files -->
                <div class="legal-prose text-sm leading-6" v-html="html" />
            </div>

            <DialogFooter class="border-t border-border px-6 py-4">
                <DialogClose as-child>
                    <Button>Close</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

<style scoped>
.legal-prose :deep(h2) {
    margin-top: 1.25rem;
    margin-bottom: 0.25rem;
    font-size: 15px;
    font-weight: 600;
}

.legal-prose :deep(h2:first-child) {
    margin-top: 0;
}

.legal-prose :deep(p) {
    color: var(--muted-foreground);
}
</style>
