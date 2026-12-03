<script setup lang="ts">
import { Reply } from '@lucide/vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { replyHref } from '@/lib/adminDashboard';
import { detailDate } from '@/lib/contentHistory';
import type { ContactMessage } from '@/types';

/**
 * Message detail drawer (HLD A7, design p5): full message, sender, received
 * time, "Mark as New" and Reply by email (mailto only; nothing is sent or
 * recorded by the website).
 */
defineProps<{
    message: ContactMessage | null;
    /** Dates in the admin's time zone after mount. */
    local: boolean;
    saving: boolean;
}>();

const emit = defineEmits<{
    close: [];
    markNew: [isNew: boolean];
}>();
</script>

<template>
    <Sheet
        :open="message !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <SheetContent
            side="right"
            class="flex w-full flex-col gap-0 p-0 sm:max-w-md"
        >
            <template v-if="message">
                <SheetHeader class="border-b border-border">
                    <StatusBadge domain="message" :status="message.status" />
                    <SheetTitle class="break-words">{{
                        message.subject
                    }}</SheetTitle>
                    <SheetDescription>
                        Received
                        {{ detailDate(message.created_at, local) }}
                    </SheetDescription>
                </SheetHeader>

                <div
                    class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4"
                >
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold">{{ message.name }}</p>
                        <p class="break-all text-muted-foreground">
                            {{ message.email }}
                        </p>
                    </div>
                    <p
                        class="rounded-lg bg-muted p-4 text-sm leading-6 break-words whitespace-pre-wrap"
                    >
                        {{ message.message }}
                    </p>
                    <div class="flex items-center gap-2 text-[13px]">
                        <button
                            id="message-mark-new"
                            type="button"
                            role="switch"
                            class="relative h-5 w-9 shrink-0 rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
                            :class="
                                message.status === 'new'
                                    ? 'bg-primary'
                                    : 'bg-input'
                            "
                            :aria-checked="message.status === 'new'"
                            :disabled="saving"
                            @click="emit('markNew', message.status !== 'new')"
                        >
                            <span
                                class="absolute top-0.5 left-0.5 size-4 rounded-full bg-card shadow-xs transition-transform"
                                :class="
                                    message.status === 'new' && 'translate-x-4'
                                "
                                aria-hidden="true"
                            />
                        </button>
                        <label for="message-mark-new">Mark as New</label>
                    </div>
                </div>

                <SheetFooter
                    class="flex-row justify-end border-t border-border"
                >
                    <Button variant="outline" @click="emit('close')">
                        Close
                    </Button>
                    <Button as-child>
                        <a :href="replyHref(message.email, message.subject)">
                            <Reply class="size-4" />
                            Reply by email
                        </a>
                    </Button>
                </SheetFooter>
            </template>
        </SheetContent>
    </Sheet>
</template>
