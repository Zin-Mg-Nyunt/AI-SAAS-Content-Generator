<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ArrowRight, Menu } from '@lucide/vue';
import { useWindowScroll } from '@vueuse/core';
import { computed, ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavButton from '@/components/NavButton.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { scrollToSection } from '@/composables/useActiveSection';
import { landingAuthLinks, landingSections } from '@/lib/landing';
import type { PublicSiteSettings } from '@/types';

/**
 * Landing navbar (HLD A4.2 §1): sticky, transparent over the hero and solid once
 * scrolled; section links scroll smoothly and highlight the section in view.
 */
const props = defineProps<{
    settings: PublicSiteSettings;
    activeSection: string | null;
}>();

const page = usePage();
const { y } = useWindowScroll();
const isScrolled = computed(() => y.value > 8);
const isMenuOpen = ref(false);

const links = computed(() =>
    landingAuthLinks(page.props.auth.user, props.settings),
);

function goTo(id: string): void {
    isMenuOpen.value = false;
    scrollToSection(id);
}
</script>

<template>
    <header
        class="sticky top-0 z-40 transition-colors duration-200"
        :class="
            isScrolled
                ? 'border-b border-border bg-background/90 backdrop-blur'
                : 'border-b border-transparent bg-transparent'
        "
    >
        <nav
            class="mx-auto flex h-16 max-w-300 items-center gap-6 px-4 sm:px-6"
            aria-label="Main"
        >
            <a
                href="#top"
                class="flex items-center gap-1 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                @click.prevent="goTo('top')"
            >
                <AppLogo :name="settings.site_name" tone="brand" />
            </a>

            <ul class="hidden items-center gap-1 lg:flex">
                <li v-for="section in landingSections" :key="section.id">
                    <a
                        :href="`#${section.id}`"
                        class="rounded-md px-2.5 py-1.5 text-sm transition-colors hover:text-foreground"
                        :class="
                            activeSection === section.id
                                ? 'font-medium text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-current="
                            activeSection === section.id ? 'true' : undefined
                        "
                        @click.prevent="goTo(section.id)"
                    >
                        {{ section.label }}
                    </a>
                </li>
            </ul>

            <div class="ml-auto flex items-center gap-2">
                <ThemeToggle />

                <template v-if="links.kind === 'guest'">
                    <NavButton
                        :href="links.login"
                        variant="ghost"
                        class="hidden lg:inline-flex"
                    >
                        Login
                    </NavButton>
                    <NavButton
                        :href="links.getStarted"
                        class="hidden sm:inline-flex"
                    >
                        Get Started
                    </NavButton>
                </template>
                <NavButton
                    v-else
                    :href="links.href"
                    class="hidden sm:inline-flex"
                >
                    {{ links.label }}
                    <ArrowRight class="size-4" />
                </NavButton>

                <Sheet v-model:open="isMenuOpen">
                    <SheetTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="lg:hidden"
                            aria-label="Open menu"
                        >
                            <Menu class="size-5" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent side="top" class="w-full">
                        <SheetHeader>
                            <SheetTitle>{{ settings.site_name }}</SheetTitle>
                            <SheetDescription class="sr-only">
                                Site navigation
                            </SheetDescription>
                        </SheetHeader>
                        <ul class="flex flex-col gap-1 px-4">
                            <li
                                v-for="section in landingSections"
                                :key="section.id"
                            >
                                <a
                                    :href="`#${section.id}`"
                                    class="flex h-11 items-center rounded-md px-3 text-[15px] hover:bg-secondary"
                                    :class="
                                        activeSection === section.id
                                            ? 'font-medium text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    @click.prevent="goTo(section.id)"
                                >
                                    {{ section.label }}
                                </a>
                            </li>
                        </ul>
                        <div class="flex flex-col gap-2 p-4">
                            <template v-if="links.kind === 'guest'">
                                <NavButton
                                    :href="links.login"
                                    variant="outline"
                                    size="lg"
                                    class="w-full"
                                >
                                    Login
                                </NavButton>
                                <NavButton
                                    :href="links.getStarted"
                                    size="lg"
                                    class="w-full"
                                >
                                    Get Started
                                </NavButton>
                            </template>
                            <NavButton
                                v-else
                                :href="links.href"
                                size="lg"
                                class="w-full"
                            >
                                {{ links.label }}
                                <ArrowRight class="size-4" />
                            </NavButton>
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </nav>
    </header>
</template>
