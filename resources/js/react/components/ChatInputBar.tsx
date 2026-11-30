import { cn } from '@/lib/utils';
import { useT } from '@saucebase/react/i18n';
import type { ComponentProps } from 'react';
import IconClose from '~icons/heroicons/x-mark';

/**
 * A strip above the message box, tucked behind its top edge: a notice, a mode, a
 * shortcut. Goes in ChatInput's `top`. Its content is the children (text or any
 * component); colours come in through `className` (`bg-orange-700 text-white`).
 */
export function ChatInputBar({
    className,
    children,
    onDismiss,
    ...props
}: ComponentProps<'div'> & {
    /** Shows a ✕ that calls it; the page decides whether the bar comes back. */
    onDismiss?: () => void;
}) {
    const t = useT();

    return (
        // pb-6/-mb-4: its bottom runs under the box, which is positioned and paints over it.
        <div
            role="status"
            className={cn(
                'bg-muted text-muted-foreground animate-in fade-in slide-in-from-bottom-2 mx-3 -mb-4 flex items-center gap-2 rounded-t-2xl px-4 pt-2 pb-6 text-sm motion-reduce:animate-none',
                className,
            )}
            {...props}
        >
            <div className="flex min-w-0 flex-1 items-center gap-2">
                {children}
            </div>
            {onDismiss && (
                <button
                    type="button"
                    aria-label={t('Dismiss')}
                    className="focus-visible:ring-ring/50 -mr-1.5 shrink-0 rounded-md p-1 opacity-70 outline-none hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-3"
                    onClick={onDismiss}
                >
                    <IconClose className="size-4" />
                </button>
            )}
        </div>
    );
}
