<script setup lang="ts">
import { Palette, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    canCreateTone,
    firstLine,
    toneCounter,
    toneUpdatedDate,
} from '@/lib/tones';
import type { CustomTone } from '@/types';

/**
 * The user's custom tones (HLD U4, design p22–p24): counter, Create (disabled at
 * the limit with an explanation), a table on wide screens and cards on phones.
 */
const props = defineProps<{
    tones: CustomTone[];
    maxTones: number;
}>();

const emit = defineEmits<{
    create: [];
    edit: [tone: CustomTone];
    delete: [tone: CustomTone];
}>();

const canCreate = computed(() =>
    canCreateTone(props.tones.length, props.maxTones),
);

const rows = computed(() =>
    props.tones.map((tone) => ({
        tone,
        sample: firstLine(tone.sample_content),
        updated: toneUpdatedDate(tone.updated_at),
    })),
);
</script>

<template>
    <section
        aria-labelledby="my-tones-title"
        class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3"
        >
            <div class="flex items-center gap-2">
                <h2 id="my-tones-title" class="text-[15px] font-semibold">
                    My tones
                </h2>
                <Badge variant="secondary" class="tabular-nums">
                    {{ toneCounter(tones.length, maxTones) }}
                </Badge>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <p
                    v-if="!canCreate"
                    id="tone-limit-reason"
                    class="text-[13px] text-muted-foreground"
                >
                    You've reached the {{ maxTones }}-tone limit. Delete one to
                    add another.
                </p>
                <Button
                    size="sm"
                    :disabled="!canCreate"
                    :aria-describedby="
                        canCreate ? undefined : 'tone-limit-reason'
                    "
                    @click="emit('create')"
                >
                    <Plus class="size-4" />
                    Create tone
                </Button>
            </div>
        </div>

        <template v-if="tones.length > 0">
            <!-- Wide screens: table. -->
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-sm">
                    <thead>
                        <tr
                            class="bg-muted/50 text-left text-[11px] font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <th scope="col" class="px-5 py-2.5 font-medium">
                                Name
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Description
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Sample (first line)
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Updated
                            </th>
                            <th scope="col" class="px-5 py-2.5">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in rows" :key="row.tone.id">
                            <td class="px-5 py-3 font-medium">
                                {{ row.tone.name }}
                            </td>
                            <td
                                class="max-w-56 px-3 py-3 text-muted-foreground"
                            >
                                {{ row.tone.description ?? '—' }}
                            </td>
                            <td class="max-w-64 px-3 py-3">
                                <span class="line-clamp-1">{{
                                    row.sample
                                }}</span>
                            </td>
                            <td
                                class="px-3 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ row.updated }}
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${row.tone.name}`"
                                        @click="emit('edit', row.tone)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Delete ${row.tone.name}`"
                                        @click="emit('delete', row.tone)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Phones and small tablets: cards. -->
            <ul class="divide-y divide-border md:hidden">
                <li
                    v-for="row in rows"
                    :key="row.tone.id"
                    class="flex min-w-0 items-start gap-3 px-5 py-3"
                >
                    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="text-sm font-medium">{{
                            row.tone.name
                        }}</span>
                        <span
                            v-if="row.tone.description"
                            class="text-[13px] text-muted-foreground"
                        >
                            {{ row.tone.description }}
                        </span>
                        <span class="truncate text-[13px]">{{
                            row.sample
                        }}</span>
                        <span class="text-xs text-subtle-foreground">
                            Updated {{ row.updated }}
                        </span>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-9"
                            :aria-label="`Edit ${row.tone.name}`"
                            @click="emit('edit', row.tone)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-9"
                            :aria-label="`Delete ${row.tone.name}`"
                            @click="emit('delete', row.tone)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>

            <p
                class="border-t border-border px-5 py-3 text-xs text-muted-foreground"
            >
                Editing a tone affects future generations only. Deleting one
                never changes saved content.
            </p>
        </template>

        <EmptyState
            v-else
            :icon="Palette"
            title="No custom tones yet"
            :description="`Paste a sample of your own writing — a post, an email, a product page — and we'll match its style. You can create up to ${maxTones}.`"
        >
            <Button size="sm" @click="emit('create')">
                <Plus class="size-4" />
                Create your first tone
            </Button>
        </EmptyState>
    </section>
</template>
