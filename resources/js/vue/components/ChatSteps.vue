<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import type { UIMessage } from 'ai';
import { computed } from 'vue';
import IconChevron from '~icons/heroicons/chevron-down';
import IconCheck from '~icons/heroicons/check-circle';
import IconError from '~icons/heroicons/exclamation-circle';
import IconSpinner from '~icons/heroicons/arrow-path';
import { toolLabel } from '../../lib/tools';

/**
 * What the assistant did before answering: its reasoning and the tools it
 * called, in the order they streamed.
 */
const props = defineProps<{
    parts: UIMessage['parts'];
    streaming?: boolean;
}>();

type Step =
    | { kind: 'reasoning'; text: string }
    | { kind: 'tool'; name: string; state: 'running' | 'done' | 'failed' };

const STATES: Record<string, 'done' | 'failed'> = { 'output-available': 'done', 'output-error': 'failed' };

const steps = computed<Step[]>(() =>
    props.parts.flatMap((part): Step[] => {
        if (part.type === 'reasoning') {
            return part.text.trim() ? [{ kind: 'reasoning', text: part.text }] : [];
        }

        if (part.type.startsWith('tool-') && 'state' in part) {
            return [{ kind: 'tool', name: part.type.slice(5), state: STATES[part.state ?? ''] ?? 'running' }];
        }

        return [];
    }),
);
</script>

<template>
    <Collapsible v-if="steps.length" :default-open="streaming" class="text-muted-foreground text-sm" data-testid="chat-steps">
        <CollapsibleTrigger class="group flex items-center gap-1 hover:text-foreground">
            {{ streaming ? $t('Working…') : $t('Steps') }}
            <IconChevron class="size-4 transition-transform group-data-[state=open]:rotate-180" />
        </CollapsibleTrigger>
        <CollapsibleContent>
            <ol class="mt-2 flex flex-col gap-2 border-l pl-3">
                <li v-for="(step, index) in steps" :key="index" class="flex items-start gap-2">
                    <template v-if="step.kind === 'reasoning'">
                        <p class="whitespace-pre-line">{{ step.text }}</p>
                    </template>
                    <template v-else>
                        <IconSpinner v-if="step.state === 'running'" class="mt-0.5 size-4 shrink-0 animate-spin" />
                        <IconCheck v-else-if="step.state === 'done'" class="mt-0.5 size-4 shrink-0" />
                        <IconError v-else class="text-destructive mt-0.5 size-4 shrink-0" />
                        <span>{{ $t(toolLabel(step.name, step.state)) }}</span>
                    </template>
                </li>
            </ol>
        </CollapsibleContent>
    </Collapsible>
</template>
