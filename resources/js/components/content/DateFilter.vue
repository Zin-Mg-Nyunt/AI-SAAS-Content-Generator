<script setup lang="ts">
import { CalendarDays, Check } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { DatePreset } from '@/lib/contentHistory';
import {
    DATE_PRESETS,
    activePreset,
    dateFilterLabel,
    localDay,
    presetRange,
} from '@/lib/contentHistory';

/**
 * Date filter of Content History (HLD U3) and Billing history (U5); user
 * decision 2026-12-01 (D-030): any date, presets ending today, or a custom
 * From/To range (inclusive).
 */
const props = defineProps<{
    from: string | null;
    to: string | null;
    /** The visitor's clock after mount (presets need it). */
    now: Date | null;
    /** Text for no date filter: "Any date" (History) or "All time" (Billing). */
    anyLabel?: string;
    /** Text of the custom range dialog. */
    customDescription?: string;
}>();

const emit = defineEmits<{
    change: [range: { from: string | null; to: string | null }];
}>();

const label = computed(() =>
    dateFilterLabel(props, props.now, props.anyLabel ?? 'Any date'),
);
const selected = computed<DatePreset | 'any' | 'custom'>(() => {
    if (props.from === null && props.to === null) {
        return 'any';
    }

    return (props.now && activePreset(props, props.now)) || 'custom';
});

function choose(preset: DatePreset): void {
    if (props.now) {
        emit('change', presetRange(preset, props.now));
    }
}

const customOpen = ref(false);
const customFrom = ref('');
const customTo = ref('');
const customError = ref<string | null>(null);

function openCustom(): void {
    customFrom.value = props.from ?? '';
    customTo.value = props.to ?? (props.now ? localDay(props.now) : '');
    customError.value = null;
    customOpen.value = true;
}

function applyCustom(): void {
    const from = customFrom.value || null;
    const to = customTo.value || null;

    if (from === null && to === null) {
        customError.value = 'Choose a start or end date.';

        return;
    }

    if (from !== null && to !== null && from > to) {
        customError.value = 'The start date must be on or before the end date.';

        return;
    }

    customOpen.value = false;
    emit('change', { from, to });
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="outline"
                class="w-full justify-start font-normal sm:w-auto"
                aria-label="Filter by date"
            >
                <CalendarDays class="size-4 text-muted-foreground" />
                <span class="truncate">{{ label }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-52">
            <DropdownMenuItem
                @select="emit('change', { from: null, to: null })"
            >
                <Check
                    class="size-4"
                    :class="selected === 'any' ? 'opacity-100' : 'opacity-0'"
                />
                {{ anyLabel ?? 'Any date' }}
            </DropdownMenuItem>
            <DropdownMenuItem
                v-for="preset in DATE_PRESETS"
                :key="preset.value"
                :disabled="now === null"
                @select="choose(preset.value)"
            >
                <Check
                    class="size-4"
                    :class="
                        selected === preset.value ? 'opacity-100' : 'opacity-0'
                    "
                />
                {{ preset.label }}
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem @select="openCustom">
                <Check
                    class="size-4"
                    :class="selected === 'custom' ? 'opacity-100' : 'opacity-0'"
                />
                Custom range…
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <Dialog v-model:open="customOpen">
        <DialogContent class="sm:max-w-sm">
            <form class="flex flex-col gap-4" @submit.prevent="applyCustom">
                <DialogHeader class="text-left">
                    <DialogTitle>Custom date range</DialogTitle>
                    <DialogDescription>
                        {{
                            customDescription ??
                            'Show content created between these days (both included).'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <Label for="history-date-from">From</Label>
                        <Input
                            id="history-date-from"
                            v-model="customFrom"
                            type="date"
                            :max="customTo || undefined"
                        />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="history-date-to">To</Label>
                        <Input
                            id="history-date-to"
                            v-model="customTo"
                            type="date"
                            :min="customFrom || undefined"
                        />
                    </div>
                </div>
                <FieldError
                    id="history-date-error"
                    :message="customError ?? undefined"
                />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="customOpen = false"
                    >
                        Cancel
                    </Button>
                    <Button type="submit">Apply</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
