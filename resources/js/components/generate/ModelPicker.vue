<script setup lang="ts">
import { computed } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { modelUnavailableNote } from '@/lib/quickGenerate';
import type { ModelChoice, OutputLanguage } from '@/types';

/**
 * AI model select (D-069): the real model name with the admin's one-line description. A model
 * that is cooling down, out of quota or without the chosen language is listed but can't be picked.
 */
const props = defineProps<{
    id: string;
    models: ModelChoice[];
    language: OutputLanguage;
    error?: string;
}>();

const model = defineModel<number | null>({ required: true });

const selected = computed(() =>
    props.models.find((choice) => choice.id === model.value),
);
const value = computed({
    get: () => (model.value === null ? undefined : String(model.value)),
    set: (id) => {
        model.value = id === undefined ? null : Number(id);
    },
});
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5">
        <Label :for="id">AI model</Label>
        <Select v-model="value" :disabled="models.length === 0">
            <SelectTrigger
                :id="id"
                class="w-full"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="`${id}-description ${id}-error`"
            >
                <SelectValue
                    :placeholder="
                        models.length > 0
                            ? 'Choose an AI model'
                            : 'No AI model available'
                    "
                >
                    <span v-if="selected" class="truncate">{{
                        selected.name
                    }}</span>
                </SelectValue>
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="choice in models"
                    :key="choice.id"
                    :value="String(choice.id)"
                    :text-value="choice.name"
                    :disabled="modelUnavailableNote(choice, language) !== null"
                >
                    <span class="flex flex-col items-start">
                        <span>
                            {{ choice.name }}
                        </span>
                        <span
                            v-if="
                                modelUnavailableNote(choice, language) ??
                                choice.description
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                modelUnavailableNote(choice, language) ??
                                choice.description
                            }}
                        </span>
                    </span>
                </SelectItem>
            </SelectContent>
        </Select>
        <p
            v-if="selected?.description"
            :id="`${id}-description`"
            class="text-xs text-muted-foreground"
        >
            {{ selected.description }}
        </p>
        <FieldError :id="`${id}-error`" :message="error" />
    </div>
</template>
