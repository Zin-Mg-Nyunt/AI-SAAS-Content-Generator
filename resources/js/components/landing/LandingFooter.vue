<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import SocialLinks from '@/components/landing/SocialLinks.vue';
import { scrollToSection } from '@/composables/useActiveSection';
import type { PublicSiteSettings } from '@/types';

/**
 * Footer (HLD A4.2 §9): logo, description from settings, section links, contact,
 * Terms and Privacy (open dialogs; /#terms and /#privacy open them directly) and
 * the copyright line.
 */
defineProps<{
    settings: PublicSiteSettings;
}>();

const emit = defineEmits<{
    openLegal: [document: 'terms' | 'privacy'];
}>();

const productLinks = [
    { id: 'features', label: 'Features' },
    { id: 'how-it-works', label: 'How It Works' },
    { id: 'templates', label: 'Templates' },
    { id: 'pricing', label: 'Pricing' },
];

const year = new Date().getFullYear();
</script>

<template>
    <footer class="border-t border-border bg-card px-4 pt-12 pb-8 sm:px-6">
        <div class="mx-auto flex max-w-300 flex-col gap-10">
            <div class="grid gap-10 lg:grid-cols-[2fr_1fr_1fr_1fr]">
                <div class="flex max-w-sm flex-col gap-3">
                    <div class="flex items-center gap-1">
                        <AppLogo :name="settings.site_name" />
                    </div>
                    <p class="text-[13px] leading-5 text-muted-foreground">
                        {{ settings.description }}
                    </p>
                </div>

                <nav aria-label="Product">
                    <h2 class="mb-3 text-[13px] font-semibold">Product</h2>
                    <ul class="flex flex-col gap-2 text-[13px]">
                        <li v-for="link in productLinks" :key="link.id">
                            <a
                                :href="`#${link.id}`"
                                class="text-link hover:underline"
                                @click.prevent="scrollToSection(link.id)"
                                >{{ link.label }}</a
                            >
                        </li>
                    </ul>
                </nav>

                <nav aria-label="Company">
                    <h2 class="mb-3 text-[13px] font-semibold">Company</h2>
                    <ul class="flex flex-col gap-2 text-[13px]">
                        <li>
                            <a
                                href="#about"
                                class="text-link hover:underline"
                                @click.prevent="scrollToSection('about')"
                                >About</a
                            >
                        </li>
                        <li>
                            <a
                                href="#contact"
                                class="text-link hover:underline"
                                @click.prevent="scrollToSection('contact')"
                                >Contact</a
                            >
                        </li>
                        <li v-if="settings.support_email">
                            <a
                                :href="`mailto:${settings.support_email}`"
                                class="break-all text-link hover:underline"
                                >{{ settings.support_email }}</a
                            >
                        </li>
                    </ul>
                </nav>

                <nav aria-label="Legal">
                    <h2 class="mb-3 text-[13px] font-semibold">Legal</h2>
                    <ul class="flex flex-col gap-2 text-[13px]">
                        <li>
                            <a
                                href="#terms"
                                class="text-link hover:underline"
                                @click.prevent="emit('openLegal', 'terms')"
                                >Terms of Service</a
                            >
                        </li>
                        <li>
                            <a
                                href="#privacy"
                                class="text-link hover:underline"
                                @click.prevent="emit('openLegal', 'privacy')"
                                >Privacy Policy</a
                            >
                        </li>
                    </ul>
                </nav>
            </div>

            <div
                class="flex flex-col-reverse gap-4 border-t border-border pt-6 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-xs text-subtle-foreground">
                    © {{ year }} {{ settings.site_name }}. All rights reserved.
                </p>
                <SocialLinks :links="settings.social_links" />
            </div>
        </div>
    </footer>
</template>
