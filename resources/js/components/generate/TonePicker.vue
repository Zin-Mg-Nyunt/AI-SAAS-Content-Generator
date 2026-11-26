<script setup lang="ts">
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectSeparator,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { toneValue } from '@/lib/quickGenerate';
import type { QuickGenerateOptions } from '@/types';

/**
 * Tone select grouped into System tones and My tones (HLD U1/U2). Values are
 * "system:3" / "custom:12" (see lib/quickGenerate.ts).
 */
defineProps<{
    id: string;
    systemTones: QuickGenerateOptions['systemTones'];
    customTones: QuickGenerateOptions['customTones'];
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>();

const model = defineModel<string | null>({ required: true });
</script>

<template>
    <Select v-model="model" :disabled="disabled">
        <SelectTrigger
            :id="id"
            class="w-full"
            :aria-invalid="invalid ? 'true' : undefined"
            :aria-describedby="describedBy"
        >
            <SelectValue placeholder="Choose a tone" />
        </SelectTrigger>
        <SelectContent>
            <SelectGroup>
                <SelectLabel>System tones</SelectLabel>
                <SelectItem
                    v-for="tone in systemTones"
                    :key="`system-${tone.id}`"
                    :value="toneValue('system', tone.id)"
                >
                    {{ tone.name }}
                </SelectItem>
            </SelectGroup>
            <template v-if="customTones.length > 0">
                <SelectSeparator />
                <SelectGroup>
                    <SelectLabel>My tones</SelectLabel>
                    <SelectItem
                        v-for="tone in customTones"
                        :key="`custom-${tone.id}`"
                        :value="toneValue('custom', tone.id)"
                    >
                        {{ tone.name }}
                    </SelectItem>
                </SelectGroup>
            </template>
        </SelectContent>
    </Select>
</template>
