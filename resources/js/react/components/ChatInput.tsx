import {
    InputGroup,
    InputGroupAddon,
    InputGroupButton,
    InputGroupTextarea,
} from '@/components/ui/input-group';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { useT } from '@saucebase/react/i18n';
import {
    forwardRef,
    type KeyboardEvent,
    type ReactNode,
    useImperativeHandle,
    useRef,
} from 'react';
import IconSend from '~icons/heroicons/arrow-up';
import IconMic from '~icons/heroicons/microphone';
import IconStop from '~icons/heroicons/stop';
import IconStopSolid from '~icons/heroicons/stop-solid';
import { type Usage, usageState } from '../../lib/usage';
import { useDictation } from '../hooks/useDictation';

export type ChatInputHandle = { focus: () => void };

/**
 * The message box: text, the model picker, voice input where the browser can listen (the
 * Web Speech API; not Firefox), send or stop. `top` holds a ChatInputBar above it (the page
 * puts the month's usage there).
 */
export const ChatInput = forwardRef<
    ChatInputHandle,
    {
        value: string;
        onValueChange: (value: string) => void;
        model: string | null;
        onModelChange: (model: string) => void;
        /** The models the admin offers. Fewer than two: no picker. */
        models: { label: string; model: string }[];
        busy?: boolean;
        usage?: Usage | null;
        top?: ReactNode;
        className?: string;
        onSend: () => void;
        onStop: () => void;
    }
>(function ChatInput(
    {
        value,
        onValueChange,
        model,
        onModelChange,
        models,
        busy,
        usage,
        top,
        className,
        onSend,
        onStop,
    },
    ref,
) {
    const t = useT();
    const form = useRef<HTMLFormElement>(null);
    const dictation = useDictation(value, onValueChange);

    // At the limit the server would refuse it: the text stays in the box instead.
    const canSend =
        value.trim() !== '' && !busy && usageState(usage ?? null) !== 'reached';

    useImperativeHandle(ref, () => ({
        focus: () => form.current?.querySelector('textarea')?.focus(),
    }));

    function send(): void {
        dictation.stop();

        if (canSend) {
            onSend();
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>): void {
        if (
            event.key === 'Enter' &&
            !event.shiftKey &&
            !event.nativeEvent.isComposing
        ) {
            event.preventDefault();
            send();
        }
    }

    return (
        <form
            ref={form}
            className={className}
            onSubmit={(event) => {
                event.preventDefault();
                send();
            }}
        >
            {top}
            {/* Opaque in dark mode too (the input's own bg-input/30 is see-through): a top bar runs under it. */}
            <InputGroup className="bg-background rounded-2xl shadow-xs dark:bg-[color-mix(in_oklab,var(--input)_30%,var(--background))]">
                <InputGroupTextarea
                    value={value}
                    onChange={(event) => onValueChange(event.target.value)}
                    placeholder={
                        dictation.listening
                            ? t('Listening…')
                            : t('Message the assistant')
                    }
                    aria-label={t('Message')}
                    rows={1}
                    maxLength={4000}
                    className="max-h-48 min-h-12"
                    data-testid="chat-input"
                    onKeyDown={onKeyDown}
                />
                <InputGroupAddon align="block-end" className="gap-1">
                    {models.length > 1 && (
                        <Select
                            value={model ?? undefined}
                            onValueChange={onModelChange}
                        >
                            {/* Narrow on phones so the buttons keep their room; the label truncates. */}
                            <SelectTrigger
                                size="sm"
                                aria-label={t('Model')}
                                className="max-w-40 border-0 shadow-none *:data-[slot=select-value]:block *:data-[slot=select-value]:truncate sm:max-w-none"
                                data-testid="chat-model"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent position="popper">
                                {models.map((option) => (
                                    <SelectItem
                                        key={option.model}
                                        value={option.model}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    <span className="flex-1" />

                    {dictation.supported && (
                        <InputGroupButton
                            type="button"
                            size="icon-sm"
                            className={cn(
                                'rounded-full',
                                // Stays red on hover: it is recording. The pulse already animates opacity.
                                dictation.listening &&
                                    'bg-destructive hover:bg-destructive dark:hover:bg-destructive animate-pulse text-white hover:text-white',
                            )}
                            aria-label={
                                dictation.listening
                                    ? t('Stop listening')
                                    : t('Speak')
                            }
                            aria-pressed={dictation.listening}
                            data-testid="chat-mic"
                            onClick={dictation.toggle}
                        >
                            {dictation.listening ? (
                                <IconStopSolid />
                            ) : (
                                <IconMic />
                            )}
                        </InputGroupButton>
                    )}

                    {busy ? (
                        <InputGroupButton
                            type="button"
                            size="icon-sm"
                            variant="secondary"
                            className="rounded-full"
                            aria-label={t('Stop')}
                            data-testid="chat-stop"
                            onClick={onStop}
                        >
                            <IconStop />
                        </InputGroupButton>
                    ) : (
                        <InputGroupButton
                            type="submit"
                            size="icon-sm"
                            variant="default"
                            className="rounded-full"
                            aria-label={t('Send')}
                            disabled={!canSend}
                            data-testid="chat-send"
                        >
                            <IconSend />
                        </InputGroupButton>
                    )}
                </InputGroupAddon>
            </InputGroup>
        </form>
    );
});
