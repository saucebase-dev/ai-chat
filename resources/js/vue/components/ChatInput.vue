<script setup lang="ts">
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupTextarea } from '@/components/ui/input-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { computed, useTemplateRef } from 'vue';
import IconMic from '~icons/heroicons/microphone';
import IconSend from '~icons/heroicons/arrow-up';
import IconStop from '~icons/heroicons/stop';
import IconStopSolid from '~icons/heroicons/stop-solid';
import { useDictation } from '../composables/useDictation';
import { type Usage, usageState } from '../../lib/usage';

/**
 * The message box: text, the model picker, voice input where the browser can
 * listen (the Web Speech API; not Firefox), send or stop. The `top` slot holds
 * a ChatInputBar above it (the page puts the month's usage there).
 */
const props = defineProps<{
    /** The models the admin offers. Fewer than two: no picker. */
    models: { label: string; model: string }[];
    busy?: boolean;
    usage?: Usage | null;
}>();

const text = defineModel<string>({ required: true });
const model = defineModel<string | null>('model', { required: true });

const emit = defineEmits<{ send: []; stop: [] }>();

const dictation = useDictation(text);

const usage = computed(() => usageState(props.usage ?? null));
// At the limit the server would refuse it: the text stays in the box instead.
const canSend = computed(() => text.value.trim() !== '' && !props.busy && usage.value !== 'reached');

function send(): void {
    dictation.stop();

    if (canSend.value) {
        emit('send');
    }
}

const form = useTemplateRef<HTMLFormElement>('form');

defineExpose({ focus: () => form.value?.querySelector('textarea')?.focus() });

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
</script>

<template>
    <form ref="form" @submit.prevent="send">
        <slot name="top" />
        <!-- Opaque in dark mode too (the input's own bg-input/30 is see-through): a top bar runs under it. -->
        <InputGroup class="bg-background rounded-2xl shadow-xs dark:bg-[color-mix(in_oklab,var(--input)_30%,var(--background))]">
            <InputGroupTextarea
                v-model="text"
                :placeholder="dictation.listening.value ? $t('Listening…') : $t('Message the assistant')"
                :aria-label="$t('Message')"
                rows="1"
                maxlength="4000"
                class="max-h-48 min-h-12"
                data-testid="chat-input"
                @keydown="onKeydown"
            />
            <InputGroupAddon align="block-end" class="gap-1">
                <!-- eslint-disable-next-line vuejs-accessibility/form-control-has-label -- Select renders no control; SelectTrigger is the labelled combobox. -->
                <Select v-if="models.length > 1" v-model="model">
                    <!-- Narrow on phones so the buttons keep their room; the label truncates. -->
                    <SelectTrigger
                        size="sm"
                        :aria-label="$t('Model')"
                        class="max-w-40 border-0 shadow-none *:data-[slot=select-value]:block *:data-[slot=select-value]:truncate sm:max-w-none"
                        data-testid="chat-model"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-for="option in models" :key="option.model" :value="option.model">
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <span class="flex-1" />

                <InputGroupButton
                    v-if="dictation.supported"
                    type="button"
                    size="icon-sm"
                    class="rounded-full"
                    :class="{
                        // Stays red on hover: it is recording. The pulse already animates opacity.
                        'bg-destructive hover:bg-destructive dark:hover:bg-destructive animate-pulse text-white hover:text-white':
                            dictation.listening.value,
                    }"
                    :aria-label="dictation.listening.value ? $t('Stop listening') : $t('Speak')"
                    :aria-pressed="dictation.listening.value"
                    data-testid="chat-mic"
                    @click="dictation.toggle()"
                >
                    <IconStopSolid v-if="dictation.listening.value" />
                    <IconMic v-else />
                </InputGroupButton>

                <InputGroupButton
                    v-if="busy"
                    type="button"
                    size="icon-sm"
                    variant="secondary"
                    class="rounded-full"
                    :aria-label="$t('Stop')"
                    data-testid="chat-stop"
                    @click="$emit('stop')"
                >
                    <IconStop />
                </InputGroupButton>
                <InputGroupButton
                    v-else
                    type="submit"
                    size="icon-sm"
                    variant="default"
                    class="rounded-full"
                    :aria-label="$t('Send')"
                    :disabled="!canSend"
                    data-testid="chat-send"
                >
                    <IconSend />
                </InputGroupButton>
            </InputGroupAddon>
        </InputGroup>
    </form>
</template>
