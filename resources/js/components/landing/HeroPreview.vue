<script setup lang="ts">
import { ChevronDown, Megaphone } from '@lucide/vue';
import { usePreferredReducedMotion } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Decorative mock of the Generate screen (HLD A4.2 §2): built from HTML/CSS so it
 * follows light and dark mode. The output "writes itself" line by line and loops;
 * with reduced motion it shows the finished text and no caret.
 */
const output = [
    {
        bold: 'Meet your new afternoon ritual.',
        text: ' Our slow-steeped cold brew lands at Shwe Café this Friday — smooth, bold and never bitter.',
    },
    {
        bold: '',
        text: 'For opening week, every cold brew is 20% off. Bring a friend.',
    },
];

const fullLength = output.reduce(
    (total, line) => total + line.bold.length + line.text.length,
    0,
);

const reducedMotion = usePreferredReducedMotion();
const shown = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

const isWriting = computed(
    () => reducedMotion.value !== 'reduce' && shown.value < fullLength,
);

/** Visible part of each line for the current character count. */
const visibleLines = computed(() => {
    let remaining = reducedMotion.value === 'reduce' ? fullLength : shown.value;

    return output.map((line) => {
        const bold = line.bold.slice(0, Math.max(0, remaining));
        remaining -= line.bold.length;
        const text = line.text.slice(0, Math.max(0, remaining));
        remaining -= line.text.length;

        return { bold, text };
    });
});

/** Index of the last line that has visible text: where the caret sits. */
const caretLine = computed(() => {
    let last = 0;

    visibleLines.value.forEach((line, index) => {
        if (line.bold || line.text) {
            last = index;
        }
    });

    return last;
});

onMounted(() => {
    if (reducedMotion.value === 'reduce') {
        return;
    }

    let pauseTicks = 0;

    timer = setInterval(() => {
        if (shown.value < fullLength) {
            shown.value += 2;

            return;
        }

        pauseTicks++;

        if (pauseTicks > 70) {
            pauseTicks = 0;
            shown.value = 0;
        }
    }, 35);
});

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div
        class="w-full overflow-hidden rounded-xl border border-border bg-card text-left shadow-lg"
        aria-hidden="true"
    >
        <div
            class="flex items-center gap-2 border-b border-border bg-muted px-4 py-2.5"
        >
            <span class="size-2 rounded-full bg-border" />
            <span class="size-2 rounded-full bg-border" />
            <span class="size-2 rounded-full bg-border" />
            <span class="ml-2 text-xs text-muted-foreground">Generate</span>
        </div>

        <div class="flex flex-col gap-3 p-4">
            <div class="flex items-center justify-between">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-accent px-2.5 py-1 text-xs font-medium text-accent-foreground"
                >
                    <Megaphone class="size-3.5" />
                    Facebook Post
                </span>
                <span class="text-xs text-muted-foreground">1 credit</span>
            </div>

            <div class="rounded-md bg-muted px-3 py-2 text-[13px]">
                Launch post for our new cold brew at Shwe Café, Yangon
            </div>

            <div class="flex items-center gap-2">
                <div
                    class="flex h-8 flex-1 items-center justify-between rounded-md border border-input px-2.5 text-[13px]"
                >
                    Friendly Expert
                    <ChevronDown class="size-3.5 text-muted-foreground" />
                </div>
                <div
                    class="flex h-8 items-center rounded-md bg-muted p-0.5 text-xs"
                >
                    <span
                        class="rounded-[5px] bg-card px-2.5 py-1 font-medium shadow-xs"
                        >English</span
                    >
                    <span class="px-2.5 py-1 text-muted-foreground"
                        >Burmese</span
                    >
                </div>
            </div>

            <div
                class="min-h-36 rounded-lg border border-border p-3 text-[13px] leading-relaxed"
            >
                <span
                    class="mb-2 inline-flex items-center gap-1.5 rounded-full bg-info-soft px-2 py-0.5 text-[11px] font-medium text-info"
                >
                    <span
                        class="size-1.5 rounded-full bg-info"
                        :class="isWriting ? 'animate-pulse' : ''"
                    />
                    {{ isWriting ? 'Writing…' : 'Completed' }}
                </span>
                <p
                    v-for="(line, index) in visibleLines"
                    :key="index"
                    class="mt-1.5 first:mt-0"
                >
                    <strong v-if="line.bold" class="font-semibold">{{
                        line.bold
                    }}</strong
                    >{{ line.text
                    }}<span
                        v-if="isWriting && index === caretLine"
                        class="ml-px inline-block h-4 w-0.5 translate-y-0.5 animate-pulse bg-primary"
                    />
                </p>
            </div>
        </div>
    </div>
</template>
