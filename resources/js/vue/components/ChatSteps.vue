<script setup lang="ts">
import { Spinner } from './ui/spinner';
import { Trace, TraceCollapsible, TraceCollapsibleContent, TraceCollapsibleTrigger, TraceIcon, TraceLine, TraceTitle } from './ui/trace';
import { toolLabel, type Step } from '../../lib/tools';
import IconBrain from '~icons/heroicons/light-bulb';
import IconCheck from '~icons/heroicons/check-circle';
import IconError from '~icons/heroicons/exclamation-circle';

/**
 * What the assistant did before answering: its reasoning and the tools it
 * called, in order, each line opening onto its detail. The parent computes the
 * steps: the SDK edits a message's parts array in place, so a child given that
 * array would never see it change.
 */
defineProps<{
    steps: Step[];
    /** The reply is still coming: an unfinished line spins. */
    streaming?: boolean;
}>();

function asJson(value: unknown): string {
    if (typeof value === 'string') {
        try {
            return JSON.stringify(JSON.parse(value), null, 2);
        } catch {
            return value;
        }
    }

    return JSON.stringify(value, null, 2);
}

const hasInput = (input: unknown) =>
    input !== undefined &&
    !(Array.isArray(input) && input.length === 0) &&
    !(typeof input === 'object' && input !== null && Object.keys(input).length === 0);
</script>

<template>
    <Trace v-if="steps.length" data-testid="chat-steps">
        <TraceCollapsible v-for="(step, index) in steps" :key="index">
            <TraceCollapsibleTrigger>
                <TraceLine v-if="step.kind === 'reasoning'" :status="streaming && step.streaming ? 'running' : undefined">
                    <TraceIcon><IconBrain /></TraceIcon>
                    <TraceTitle :class="{ shimmer: streaming && step.streaming }">
                        {{ streaming && step.streaming ? $t('Thinking…') : $t('Thought') }}
                    </TraceTitle>
                </TraceLine>
                <TraceLine
                    v-else
                    :status="step.state === 'failed' ? 'error' : step.state === 'running' && streaming ? 'running' : undefined"
                >
                    <TraceIcon>
                        <Spinner v-if="step.state === 'running' && streaming" />
                        <IconError v-else-if="step.state === 'failed'" />
                        <IconCheck v-else />
                    </TraceIcon>
                    <TraceTitle>{{ $t(toolLabel(step.name, step.state)) }}</TraceTitle>
                </TraceLine>
            </TraceCollapsibleTrigger>
            <TraceCollapsibleContent>
                <p v-if="step.kind === 'reasoning'" class="text-sm whitespace-pre-line">{{ step.text }}</p>
                <div v-else class="flex flex-col gap-2 text-xs">
                    <pre v-if="hasInput(step.input)" class="bg-muted overflow-x-auto rounded-md p-2 font-mono">{{
                        asJson(step.input)
                    }}</pre>
                    <p v-if="step.error" class="text-destructive">{{ step.error }}</p>
                    <pre v-else-if="step.output !== undefined" class="bg-muted max-h-48 overflow-auto rounded-md p-2 font-mono">{{
                        asJson(step.output)
                    }}</pre>
                </div>
            </TraceCollapsibleContent>
        </TraceCollapsible>
    </Trace>
</template>
