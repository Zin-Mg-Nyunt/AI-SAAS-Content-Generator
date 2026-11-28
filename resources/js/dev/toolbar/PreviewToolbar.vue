<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Eye, LayoutList, Moon, Sun } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { findPreviewScreen } from '@/dev/screens';

/**
 * Preview-only floating toolbar (D-012): switches persona, maintenance mode, page
 * state and theme on /dev/ui screens. Mounted by mountPreviewToolbar.ts in dev builds only.
 */
const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

/** Starts collapsed on phones so it doesn't cover the page under review. */
const isOpen = ref(window.innerWidth >= 640);

// Defensive: props are undefined until Inertia has its first page.
const preview = computed(() => page.props?.preview);
const currentUrl = computed(
    () => new URL(page.url ?? '/', window.location.origin),
);
const screen = computed(() => findPreviewScreen(currentUrl.value.pathname));
const currentState = computed(
    () =>
        currentUrl.value.searchParams.get('state') ??
        screen.value?.states?.[0] ??
        '',
);

const personas = ['guest', 'unverified', 'user', 'admin'] as const;

function visitWith(changes: Record<string, string>): void {
    const url = new URL(currentUrl.value);

    for (const [key, value] of Object.entries(changes)) {
        url.searchParams.set(key, value);
    }

    router.visit(`${url.pathname}${url.search}`, { preserveScroll: true });
}

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <div
        v-if="preview?.enabled"
        data-preview-only="__PREVIEW_ONLY__"
        class="fixed bottom-4 left-4 z-50 w-64 rounded-lg border border-border bg-popover text-popover-foreground shadow-lg"
    >
        <button
            type="button"
            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-expanded="isOpen"
            @click="isOpen = !isOpen"
        >
            <Eye class="size-3.5 text-link" />
            Preview · mock data
            <ChevronDown
                class="ml-auto size-3.5 transition-transform"
                :class="isOpen ? '' : '-rotate-90'"
            />
        </button>

        <div
            v-if="isOpen"
            class="flex flex-col gap-3 border-t border-border p-3 text-xs"
        >
            <label class="flex flex-col gap-1">
                <span class="text-muted-foreground">Persona</span>
                <select
                    class="h-8 rounded-md border border-input bg-background px-2"
                    :value="preview.persona"
                    @change="
                        visitWith({
                            as: ($event.target as HTMLSelectElement).value,
                        })
                    "
                >
                    <option
                        v-for="persona in personas"
                        :key="persona"
                        :value="persona"
                    >
                        {{ persona }}
                    </option>
                </select>
            </label>

            <label v-if="screen?.states?.length" class="flex flex-col gap-1">
                <span class="text-muted-foreground">Page state</span>
                <select
                    class="h-8 rounded-md border border-input bg-background px-2"
                    :value="currentState"
                    @change="
                        visitWith({
                            state: ($event.target as HTMLSelectElement).value,
                        })
                    "
                >
                    <option
                        v-for="state in screen.states"
                        :key="state"
                        :value="state"
                    >
                        {{ state }}
                    </option>
                </select>
            </label>

            <label class="flex items-center justify-between gap-2">
                <span class="text-muted-foreground">Maintenance mode</span>
                <input
                    type="checkbox"
                    class="size-4 accent-primary"
                    :checked="preview.maintenance"
                    @change="
                        visitWith({
                            maintenance: ($event.target as HTMLInputElement)
                                .checked
                                ? '1'
                                : '0',
                        })
                    "
                />
            </label>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="inline-flex h-8 flex-1 items-center justify-center gap-1.5 rounded-md border border-border hover:bg-secondary"
                    @click="toggleTheme"
                >
                    <Sun
                        v-if="resolvedAppearance === 'dark'"
                        class="size-3.5"
                    />
                    <Moon v-else class="size-3.5" />
                    Theme
                </button>
                <Link
                    href="/dev/ui"
                    class="inline-flex h-8 flex-1 items-center justify-center gap-1.5 rounded-md border border-border hover:bg-secondary"
                >
                    <LayoutList class="size-3.5" />
                    All screens
                </Link>
            </div>
        </div>
    </div>
</template>
