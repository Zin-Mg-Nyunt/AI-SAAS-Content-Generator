<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { Monitor, Moon, Sun } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { useSettingsActions } from '@/composables/actions/settings';
import { useAppearance } from '@/composables/useAppearance';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { cn } from '@/lib/utils';
import type { Appearance } from '@/types';
import SettingsCard from './SettingsCard.vue';

/**
 * Appearance tab (HLD U6, design p10): Light / Dark / System. Applied at once
 * in this browser and saved to the account (`users.theme`).
 */
const props = defineProps<{
    theme: Appearance;
}>();

const settings = useSettingsActions();
const { appearance, updateAppearance } = useAppearance();

/** Server value first (same SSR and first render), then this browser's choice. */
const selected = ref<Appearance>(props.theme);

onMounted(() => {
    selected.value = appearance.value;
});

const options: { value: Appearance; label: string; icon: LucideIcon }[] = [
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'system', label: 'System', icon: Monitor },
];

async function choose(value: Appearance): Promise<void> {
    if (value === selected.value) {
        return;
    }

    selected.value = value;
    updateAppearance(value);

    const result = await settings.saveTheme(value);

    if (!result.ok && result.message) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}
</script>

<template>
    <SettingsCard
        title="Appearance"
        description="Saved to your account and applied before the page paints."
    >
        <div
            role="radiogroup"
            aria-label="Theme"
            class="grid grid-cols-1 gap-3 sm:grid-cols-3"
        >
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                role="radio"
                :aria-checked="selected === option.value"
                :class="
                    cn(
                        'flex flex-col gap-2 rounded-lg border p-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        selected === option.value
                            ? 'border-primary ring-1 ring-primary'
                            : 'border-border hover:border-ring/60',
                    )
                "
                @click="choose(option.value)"
            >
                <!-- Fixed preview colours: they show each theme regardless of the current one. -->
                <span
                    aria-hidden="true"
                    class="flex h-14 overflow-hidden rounded-md border border-black/10"
                >
                    <template v-if="option.value === 'system'">
                        <span class="flex-1 bg-[#f4f4f6]" />
                        <span class="flex-1 bg-[#0d1017]" />
                    </template>
                    <span
                        v-else
                        class="flex flex-1 gap-1 p-1.5"
                        :class="
                            option.value === 'light'
                                ? 'bg-[#f4f4f6]'
                                : 'bg-[#0d1017]'
                        "
                    >
                        <span
                            class="w-1/4 rounded-sm"
                            :class="
                                option.value === 'light'
                                    ? 'bg-white'
                                    : 'bg-[#1a1f2b]'
                            "
                        />
                        <span
                            class="flex-1 rounded-sm"
                            :class="
                                option.value === 'light'
                                    ? 'bg-white'
                                    : 'bg-[#1a1f2b]'
                            "
                        />
                    </span>
                </span>
                <span
                    class="flex items-center gap-1.5 px-1 pb-0.5 text-sm font-medium"
                >
                    <component
                        :is="option.icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{ option.label }}
                </span>
            </button>
        </div>
    </SettingsCard>
</template>
