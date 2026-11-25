<script setup lang="ts">
import { computed } from 'vue';
import type { SocialPlatform } from '@/types';

/**
 * Social media links from settings (HLD A4.2 §8, G-3): only configured platforms are
 * rendered. Icons are short text marks because the icon set has no brand logos.
 */
const props = defineProps<{
    links: Partial<Record<SocialPlatform, string>>;
}>();

const platforms: Record<SocialPlatform, { label: string; mark: string }> = {
    facebook: { label: 'Facebook', mark: 'f' },
    instagram: { label: 'Instagram', mark: 'ig' },
    x: { label: 'X', mark: 'X' },
    linkedin: { label: 'LinkedIn', mark: 'in' },
    youtube: { label: 'YouTube', mark: '▶' },
    tiktok: { label: 'TikTok', mark: 'tt' },
};

const configured = computed(() =>
    (Object.keys(platforms) as SocialPlatform[])
        .filter((platform) => Boolean(props.links[platform]))
        .map((platform) => ({
            platform,
            url: props.links[platform] as string,
            ...platforms[platform],
        })),
);
</script>

<template>
    <ul v-if="configured.length > 0" class="flex flex-wrap gap-2">
        <li v-for="link in configured" :key="link.platform">
            <a
                :href="link.url"
                target="_blank"
                rel="noopener noreferrer"
                :aria-label="link.label"
                :title="link.label"
                class="flex size-9 items-center justify-center rounded-md border border-border bg-card text-xs font-semibold text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                {{ link.mark }}
            </a>
        </li>
    </ul>
</template>
