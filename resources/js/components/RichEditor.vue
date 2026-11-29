<script setup lang="ts">
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    Italic,
    Link as LinkIcon,
    List,
    ListOrdered,
    Redo2,
    Underline,
    Undo2,
} from '@lucide/vue';
import TextAlign from '@tiptap/extension-text-align';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { Component } from 'vue';
import { onBeforeUnmount, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { normaliseLinkUrl } from '@/lib/richEditor';
import { RICH_TEXT_CLASSES } from '@/lib/richText';

/**
 * The one TipTap editor (HLD C1 `RichEditor`, U2 Completed, U3a Content
 * Detail) with the required toolbar: Bold, Italic, Underline, H1–H3, bullet
 * and numbered lists, alignment, link, undo/redo (design p10). `content` is
 * the server's sanitised HTML (C7.4); edits are reported through `change`
 * and never saved here (G-28: only the explicit Save does).
 */
const props = defineProps<{
    content: string;
    /** Accessible name of the editing area. */
    label: string;
}>();

const emit = defineEmits<{
    change: [html: string];
}>();

const editor = useEditor({
    content: props.content,
    extensions: [
        StarterKit.configure({
            link: { openOnClick: false, autolink: true },
        }),
        TextAlign.configure({ types: ['heading', 'paragraph'] }),
    ],
    editorProps: {
        attributes: {
            class: `min-h-48 px-4 py-4 outline-none sm:px-5 ${RICH_TEXT_CLASSES}`,
            'aria-label': props.label,
            'aria-multiline': 'true',
            role: 'textbox',
        },
    },
    onUpdate: ({ editor: instance }) => emit('change', instance.getHTML()),
});

onBeforeUnmount(() => editor.value?.destroy());

type Tool = {
    label: string;
    icon?: Component;
    text?: string;
    active: () => boolean;
    run: () => void;
};

function chain() {
    return editor.value!.chain().focus();
}

const groups: Tool[][] = [
    [
        {
            label: 'Bold',
            icon: Bold,
            active: () => editor.value?.isActive('bold') ?? false,
            run: () => chain().toggleBold().run(),
        },
        {
            label: 'Italic',
            icon: Italic,
            active: () => editor.value?.isActive('italic') ?? false,
            run: () => chain().toggleItalic().run(),
        },
        {
            label: 'Underline',
            icon: Underline,
            active: () => editor.value?.isActive('underline') ?? false,
            run: () => chain().toggleUnderline().run(),
        },
    ],
    ([1, 2, 3] as const).map((level) => ({
        label: `Heading ${level}`,
        text: `H${level}`,
        active: () => editor.value?.isActive('heading', { level }) ?? false,
        run: () => chain().toggleHeading({ level }).run(),
    })),
    [
        {
            label: 'Bullet list',
            icon: List,
            active: () => editor.value?.isActive('bulletList') ?? false,
            run: () => chain().toggleBulletList().run(),
        },
        {
            label: 'Numbered list',
            icon: ListOrdered,
            active: () => editor.value?.isActive('orderedList') ?? false,
            run: () => chain().toggleOrderedList().run(),
        },
    ],
    (
        [
            ['left', 'Align left', AlignLeft],
            ['center', 'Align center', AlignCenter],
            ['right', 'Align right', AlignRight],
        ] as const
    ).map(([align, label, icon]) => ({
        label,
        icon,
        active: () => editor.value?.isActive({ textAlign: align }) ?? false,
        run: () => chain().setTextAlign(align).run(),
    })),
    [
        {
            label: 'Link',
            icon: LinkIcon,
            active: () => editor.value?.isActive('link') ?? false,
            run: () => openLinkDialog(),
        },
    ],
];

const linkOpen = ref(false);
const linkUrl = ref('');
const linkError = ref<string | null>(null);

function openLinkDialog(): void {
    linkUrl.value = editor.value?.getAttributes('link').href ?? '';
    linkError.value = null;
    linkOpen.value = true;
}

function applyLink(): void {
    if (linkUrl.value.trim() === '') {
        chain().extendMarkRange('link').unsetLink().run();
        linkOpen.value = false;

        return;
    }

    const href = normaliseLinkUrl(linkUrl.value);

    if (href === null) {
        linkError.value =
            'Enter a web address, for example https://example.com';

        return;
    }

    chain().extendMarkRange('link').setLink({ href }).run();
    linkOpen.value = false;
}

defineExpose({
    getHTML: (): string => editor.value?.getHTML() ?? props.content,
    getText: (): string =>
        editor.value?.getText({ blockSeparator: '\n\n' }) ?? '',
});
</script>

<template>
    <div class="flex min-w-0 flex-col">
        <div
            role="toolbar"
            aria-label="Formatting"
            class="sticky top-0 z-10 flex min-w-0 flex-wrap items-center gap-0.5 border-b border-border bg-card px-2 py-1.5"
        >
            <template v-for="(group, index) in groups" :key="index">
                <span
                    v-if="index > 0"
                    class="mx-1 h-5 w-px bg-border"
                    aria-hidden="true"
                />
                <Button
                    v-for="tool in group"
                    :key="tool.label"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-8 min-w-8 px-2 text-[13px] data-[active=true]:bg-accent data-[active=true]:text-accent-foreground"
                    :data-active="tool.active()"
                    :aria-pressed="tool.active()"
                    :aria-label="tool.label"
                    :title="tool.label"
                    :disabled="!editor"
                    @click="tool.run()"
                >
                    <component
                        :is="tool.icon"
                        v-if="tool.icon"
                        class="size-4"
                    />
                    <span v-else class="font-semibold">{{ tool.text }}</span>
                </Button>
            </template>
            <span class="ml-auto flex items-center gap-0.5">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-8 min-w-8 px-2"
                    aria-label="Undo"
                    title="Undo"
                    :disabled="!editor?.can().undo()"
                    @click="chain().undo().run()"
                >
                    <Undo2 class="size-4" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-8 min-w-8 px-2"
                    aria-label="Redo"
                    title="Redo"
                    :disabled="!editor?.can().redo()"
                    @click="chain().redo().run()"
                >
                    <Redo2 class="size-4" />
                </Button>
            </span>
        </div>

        <EditorContent :editor="editor" />

        <Dialog v-model:open="linkOpen">
            <DialogContent class="sm:max-w-md">
                <form class="flex flex-col gap-4" @submit.prevent="applyLink">
                    <DialogHeader class="text-left">
                        <DialogTitle>Link</DialogTitle>
                        <DialogDescription>
                            Add a web address to the selected text. Leave it
                            empty to remove the link.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="flex flex-col gap-1.5">
                        <Label for="rich-editor-link">Web address</Label>
                        <Input
                            id="rich-editor-link"
                            v-model="linkUrl"
                            inputmode="url"
                            placeholder="https://example.com"
                            :aria-invalid="linkError ? 'true' : undefined"
                            aria-describedby="rich-editor-link-error"
                        />
                        <p
                            v-if="linkError"
                            id="rich-editor-link-error"
                            class="text-[13px] text-danger"
                        >
                            {{ linkError }}
                        </p>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="linkOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit">Apply</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
