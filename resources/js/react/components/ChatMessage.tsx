import { cn } from '@/lib/utils';
import { useT } from '@saucebase/react/i18n';
import type { UIMessage } from 'ai';
import type { ComponentProps } from 'react';
import IconRetry from '~icons/heroicons/arrow-path';
import {
    imagesIn,
    showsNothing,
    sourcesIn,
    type Step,
    stepsIn,
} from '../../lib/tools';
import { ChatImage } from './ChatImage';
import { ChatMarkdown } from './ChatMarkdown';
import { ChatSources } from './ChatSources';
import { ChatSteps } from './ChatSteps';
import { Bubble, BubbleContent } from './ui/bubble';
import { Button } from './ui/button';
import { CodeBlockCopyButton } from './ui/code-block';
import { Message, MessageContent, MessageFooter } from './ui/message';

type Parts = Parameters<typeof stepsIn>[0];

// Before the first words: the same line the reasoning will take over, so nothing moves.
const waiting: Step[] = [{ kind: 'reasoning', text: '', streaming: true }];

/** One turn of the conversation: the user's bubble, or the assistant's steps, answer and its actions. */
export function ChatMessage({
    message,
    streaming,
    last,
    onRetry,
    ...props
}: Omit<ComponentProps<'div'>, 'children'> & {
    message: Pick<UIMessage, 'id' | 'role' | 'parts'>;
    streaming?: boolean;
    /** The newest reply: it can be asked again. */
    last?: boolean;
    onRetry?: () => void;
}) {
    const t = useT();
    const text = message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join('');

    if (message.role === 'user') {
        return (
            <Message align="end" data-testid="chat-message-user" {...props}>
                <Bubble align="end" variant="muted">
                    <BubbleContent className="whitespace-pre-wrap">
                        {text}
                    </BubbleContent>
                </Bubble>
            </Message>
        );
    }

    const parts = message.parts as Parts;

    return (
        <Message
            className="group/reply"
            data-testid="chat-message-assistant"
            {...props}
        >
            <MessageContent>
                <ChatSteps
                    steps={
                        streaming && showsNothing(message.parts)
                            ? waiting
                            : stepsIn(parts)
                    }
                    streaming={streaming}
                />
                {imagesIn(parts).map((image) => (
                    <ChatImage key={image.url} image={image} />
                ))}
                {text && <ChatMarkdown content={text} />}
                <ChatSources sources={sourcesIn(parts)} />
            </MessageContent>
            {text && !streaming && (
                <MessageFooter
                    className={cn(
                        'opacity-0 transition-opacity group-focus-within/reply:opacity-100 group-hover/reply:opacity-100 [@media(hover:none)]:opacity-100',
                        last && 'opacity-100',
                    )}
                >
                    <CodeBlockCopyButton
                        value={text}
                        aria-label={t('Copy reply')}
                        data-testid="chat-copy"
                    />
                    {last && (
                        <Button
                            variant="ghost"
                            size="icon-xs"
                            aria-label={t('Ask again')}
                            data-testid="chat-retry"
                            onClick={onRetry}
                        >
                            <IconRetry />
                        </Button>
                    )}
                </MessageFooter>
            )}
        </Message>
    );
}
