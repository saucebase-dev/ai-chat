import { Link } from '@inertiajs/react';
import { useT } from '@saucebase/react/i18n';
import { type Usage, usageState } from '../../lib/usage';
import { useStored } from '../hooks/useStored';
import { ChatInputBar } from './ChatInputBar';

const month = () => new Date().toISOString().slice(0, 7);

/**
 * The month's messages, above the box: a muted bar from 80% of the allowance (dismissed
 * until next month), an orange one at the limit, which stays.
 */
export function ChatUsageBar({ usage }: { usage: Usage | null }) {
    const t = useT();
    const [dismissed, setDismissed] = useStored('ai-chat:usage-dismissed', '');
    const state = usageState(usage);

    if (!usage) {
        return null;
    }

    const upgrade = (className: string) =>
        usage.upgrade_url && (
            <Link
                href={usage.upgrade_url}
                className={className}
                data-testid="chat-upgrade"
            >
                {t('Upgrade')}
            </Link>
        );

    if (state === 'reached') {
        return (
            <ChatInputBar
                className="bg-orange-700 text-white"
                data-testid="chat-usage"
            >
                <span>
                    {t("You've used all :limit messages this month.", {
                        limit: String(usage.limit),
                    })}
                </span>
                {upgrade(
                    'font-medium underline underline-offset-2 hover:no-underline',
                )}
            </ChatInputBar>
        );
    }

    if (state === 'counting' && dismissed !== month()) {
        return (
            <ChatInputBar
                data-testid="chat-usage"
                onDismiss={() => setDismissed(month())}
            >
                <span className="tabular-nums">
                    {t("You've used :used of :limit messages this month.", {
                        used: String(usage.used),
                        limit: String(usage.limit),
                    })}
                </span>
                {upgrade(
                    'text-foreground font-medium underline underline-offset-2 hover:no-underline',
                )}
            </ChatInputBar>
        );
    }

    return null;
}
