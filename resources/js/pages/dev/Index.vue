<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Eye } from '@lucide/vue';
import { computed } from 'vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Toaster } from '@/components/ui/sonner';
import type { PreviewGroup, PreviewScreen } from '@/dev/screens';
import { previewScreens } from '@/dev/screens';

/** Preview-only: index of every HLD screen and its preview status (D-010, D-012). */
const page = usePage();

const groups: PreviewGroup[] = [
    'Public',
    'Auth',
    'User',
    'Admin',
    'Preview tools',
];

const screensByGroup = computed(() =>
    groups.map((group) => ({
        group,
        screens: previewScreens.filter((screen) => screen.group === group),
    })),
);

const readyCount = previewScreens.filter(
    (screen) => screen.status === 'ready' && screen.group !== 'Preview tools',
).length;
const totalCount = previewScreens.filter(
    (screen) => screen.group !== 'Preview tools',
).length;

function screenHref(screen: PreviewScreen, state?: string): string {
    const params = new URLSearchParams();

    if (screen.persona) {
        params.set('as', screen.persona);
    }

    if (state) {
        params.set('state', state);
    }

    const query = params.toString();

    return query ? `${screen.previewPath}?${query}` : screen.previewPath;
}

const personas = ['guest', 'unverified', 'user', 'admin'] as const;
</script>

<template>
    <Head title="UI preview" />
    <div
        class="min-h-svh bg-background text-foreground"
        data-preview-only="__PREVIEW_ONLY__"
    >
        <header class="border-b border-border bg-card">
            <div
                class="mx-auto flex max-w-310 items-center gap-3 px-4 py-4 sm:px-8"
            >
                <div
                    class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground"
                >
                    <Eye class="size-4" />
                </div>
                <div class="min-w-0">
                    <h1 class="text-[15px] font-semibold">UI preview</h1>
                    <p class="text-xs text-muted-foreground">
                        Mock data only · local environment · {{ readyCount }} /
                        {{ totalCount }} screens ready
                    </p>
                </div>
                <div class="ml-auto flex items-center gap-2">
                    <span class="hidden text-xs text-muted-foreground sm:inline"
                        >Persona:
                        <strong class="text-foreground">{{
                            page.props.preview?.persona
                        }}</strong></span
                    >
                    <ThemeToggle />
                </div>
            </div>
        </header>

        <main class="mx-auto flex max-w-310 flex-col gap-8 px-4 py-8 sm:px-8">
            <section
                class="rounded-lg border border-border bg-card p-5 text-sm text-muted-foreground"
            >
                <p>
                    Every screen in the HLD page inventory (A3). Screens marked
                    <strong class="text-foreground">pending</strong> are built
                    in the UI phase shown. Switch the persona, maintenance mode,
                    page state and theme with the floating
                    <strong class="text-foreground">Preview</strong> toolbar on
                    any screen.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="text-xs font-medium text-foreground"
                        >Open as:</span
                    >
                    <Link
                        v-for="persona in personas"
                        :key="persona"
                        :href="`/dev/ui?as=${persona}`"
                        class="rounded-full border border-border px-2.5 py-0.5 text-xs hover:bg-secondary"
                        :class="
                            page.props.preview?.persona === persona
                                ? 'border-primary bg-accent text-accent-foreground'
                                : ''
                        "
                    >
                        {{ persona }}
                    </Link>
                </div>
            </section>

            <section
                v-for="{ group, screens } in screensByGroup"
                :key="group"
                class="flex flex-col gap-3"
            >
                <h2
                    class="text-xs font-semibold tracking-wide text-subtle-foreground uppercase"
                >
                    {{ group }}
                </h2>
                <div
                    class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-card"
                >
                    <div
                        v-for="screen in screens"
                        :key="screen.previewPath"
                        class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <Link
                                    v-if="screen.status === 'ready'"
                                    :href="screenHref(screen)"
                                    class="inline-flex items-center gap-1 text-sm font-medium text-link hover:underline"
                                >
                                    {{ screen.title }}
                                    <ArrowUpRight class="size-3.5" />
                                </Link>
                                <span v-else class="text-sm font-medium">{{
                                    screen.title
                                }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                <code>{{ screen.realPath }}</code> · HLD
                                {{ screen.hld }} · UI phase
                                {{ screen.uiPhase }}
                            </p>
                            <div
                                v-if="
                                    screen.states && screen.status === 'ready'
                                "
                                class="mt-2 flex flex-wrap gap-1.5"
                            >
                                <Link
                                    v-for="state in screen.states"
                                    :key="state"
                                    :href="screenHref(screen, state)"
                                    class="rounded-full bg-secondary px-2 py-0.5 text-xs hover:bg-accent hover:text-accent-foreground"
                                >
                                    {{ state }}
                                </Link>
                            </div>
                        </div>
                        <span
                            class="inline-flex h-5.5 w-fit shrink-0 items-center gap-1.5 rounded-full px-2 text-xs font-medium"
                            :class="
                                screen.status === 'ready'
                                    ? 'bg-success-soft text-success'
                                    : 'bg-neutral-soft text-neutral'
                            "
                        >
                            <span
                                class="size-1.5 rounded-full"
                                :class="
                                    screen.status === 'ready'
                                        ? 'bg-success'
                                        : 'bg-neutral'
                                "
                            />
                            {{
                                screen.status === 'ready' ? 'Ready' : 'Pending'
                            }}
                        </span>
                    </div>
                </div>
            </section>
        </main>
        <Toaster />
    </div>
</template>
