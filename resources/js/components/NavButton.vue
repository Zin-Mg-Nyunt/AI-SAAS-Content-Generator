<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ButtonVariants } from '@/components/ui/button';
import { Button } from '@/components/ui/button';
import { useNavTarget } from '@/lib/navigation';

/**
 * A button that navigates to an app page. When the page can't be opened yet
 * (see lib/navigation.ts) it renders disabled with a "Coming soon" hint.
 */
const props = defineProps<{
    href: NonNullable<InertiaLinkProps['href']>;
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
    class?: string;
}>();

const navTarget = useNavTarget();
const target = computed(() => navTarget(props.href));
</script>

<template>
    <Button
        v-if="target.available"
        :variant="variant"
        :size="size"
        :class="props.class"
        as-child
    >
        <Link :href="target.href">
            <slot />
        </Link>
    </Button>
    <Button
        v-else
        :variant="variant"
        :size="size"
        :class="props.class"
        disabled
        title="Coming soon"
    >
        <slot />
    </Button>
</template>
