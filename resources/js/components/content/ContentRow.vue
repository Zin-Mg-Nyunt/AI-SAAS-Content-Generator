<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Copy, Download, Ellipsis, ExternalLink, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { historyDate } from '@/lib/contentHistory';
import { LANGUAGE_LABELS } from '@/lib/dashboard';
import { useNavTarget } from '@/lib/navigation';
import { templateIcon } from '@/lib/templateIcons';
import type { ContentListItem } from '@/types';

/**
 * One Content History row (HLD U3, design p16): template icon, prompt as the
 * title (opens the detail), snippet, template · tone · language, date and
 * the row menu (Open, Copy, Export TXT, Delete).
 */
const props = defineProps<{
    item: ContentListItem;
    /** The visitor's clock after mount (null on the first render). */
    now: Date | null;
    /** Copy is loading this item's full text (D-050). */
    copying?: boolean;
}>();

const emit = defineEmits<{
    copy: [];
    export: [];
    delete: [];
}>();

const navTarget = useNavTarget();
const target = computed(() => navTarget(`/content/${props.item.id}`));
const icon = computed(() => templateIcon(props.item.template.icon));
const lang = computed(() => (props.item.language === 'my' ? 'my' : undefined));
</script>

<template>
    <li class="relative flex min-w-0 items-start gap-3 px-4 py-3.5 sm:px-5">
        <span
            class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md border border-border text-muted-foreground"
            aria-hidden="true"
        >
            <component :is="icon" class="size-4" />
        </span>

        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <component
                    :is="target.available ? Link : 'span'"
                    v-bind="target.available ? { href: target.href } : {}"
                    class="min-w-0 truncate text-sm font-semibold"
                    :class="
                        target.available &&
                        'rounded-sm after:absolute after:inset-0 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
                    "
                    :lang="lang"
                >
                    {{ item.title }}
                </component>
                <time
                    :datetime="item.created_at"
                    class="shrink-0 pt-0.5 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                >
                    {{ historyDate(item.created_at, now) }}
                </time>
            </div>
            <p class="truncate text-[13px] text-muted-foreground" :lang="lang">
                {{ item.snippet }}
            </p>
            <div
                class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-subtle-foreground"
            >
                <span class="truncate">
                    {{ item.template.name }}
                    <span v-if="!item.template.available">
                        (no longer available)</span
                    >
                </span>
                <span aria-hidden="true">·</span>
                <span class="truncate">
                    {{ item.tone.name }}
                    <span v-if="!item.tone.available">
                        (no longer available)</span
                    >
                </span>
                <span aria-hidden="true">·</span>
                <Badge variant="outline" class="px-1.5 py-0 text-[11px]">
                    {{ LANGUAGE_LABELS[item.language] }}
                </Badge>
            </div>
        </div>

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="relative z-10 -mt-1 -mr-2 size-8 shrink-0"
                    :aria-label="`Actions for ${item.title}`"
                >
                    <Ellipsis class="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-44">
                <DropdownMenuItem v-if="target.available" as-child>
                    <Link :href="target.href">
                        <ExternalLink class="size-4" />
                        Open
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem :disabled="copying" @select="emit('copy')">
                    <Copy class="size-4" />
                    {{ copying ? 'Copying…' : 'Copy' }}
                </DropdownMenuItem>
                <DropdownMenuItem @select="emit('export')">
                    <Download class="size-4" />
                    Export TXT
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    variant="destructive"
                    @select="emit('delete')"
                >
                    <Trash2 class="size-4" />
                    Delete
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </li>
</template>
