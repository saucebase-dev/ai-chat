import { useT } from '@saucebase/react/i18n';
import { useEffect, useRef } from 'react';
import IconArrowDown from '~icons/heroicons/arrow-down';
import {
    MessageScrollerButton,
    useMessageScroller,
} from './ui/message-scroller';

/**
 * The end of the chat. A new question takes the view to the end once, so it shows above the
 * box; then the reply never drags the view, and while the end is out of view this button sits
 * over it, as in ChatGPT: dots while the reply streams below, then an arrow; either goes there.
 */
export function ChatScrollButton({
    busy,
    question,
}: {
    busy?: boolean;
    /**
     * The id of the chat's last question: another one was just asked. Not a count of them,
     * which older messages loaded above also raise (the view then slid off them to the end).
     */
    question: string | undefined;
}) {
    const t = useT();
    const { scrollToEnd } = useMessageScroller();
    const before = useRef(question);

    useEffect(() => {
        if (question !== before.current) {
            scrollToEnd({ behavior: 'smooth' });
        }

        before.current = question;
    }, [question, scrollToEnd]);

    return (
        <MessageScrollerButton direction="end" className="shadow-sm">
            {busy ? (
                <span
                    className="flex items-center gap-0.5"
                    data-chat-dots
                    data-testid="chat-dots"
                >
                    <span />
                    <span />
                    <span />
                </span>
            ) : (
                <IconArrowDown />
            )}
            <span className="sr-only">
                {busy ? t('Generating response') : t('Scroll to the end')}
            </span>
        </MessageScrollerButton>
    );
}
