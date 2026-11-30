import { useT } from '@saucebase/react/i18n';
import IconLink from '~icons/heroicons/link';
import type { Source } from '../../lib/tools';
import { HoverCard, HoverCardContent, HoverCardTrigger } from './ui/hover-card';

const host = (url: string) => new URL(url).hostname.replace(/^www\./, '');

/** The links a reply cited, under it: a chip each, the full title and address on hover. */
export function ChatSources({ sources }: { sources: Source[] }) {
    const t = useT();

    if (!sources.length) {
        return null;
    }

    return (
        <div
            className="flex flex-wrap items-center gap-1.5"
            data-testid="chat-sources"
        >
            <span className="text-muted-foreground text-xs">
                {t('Sources')}
            </span>
            {sources.map((source, index) => (
                <HoverCard key={source.url} openDelay={200}>
                    <HoverCardTrigger asChild>
                        <a
                            href={source.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="bg-muted text-muted-foreground hover:text-foreground inline-flex max-w-48 items-center gap-1 rounded-full px-2 py-0.5 text-xs transition-colors"
                            data-testid="chat-source"
                        >
                            <span className="tabular-nums">{index + 1}</span>
                            <span className="truncate">{host(source.url)}</span>
                        </a>
                    </HoverCardTrigger>
                    <HoverCardContent className="w-72 text-sm">
                        <p className="font-medium">{source.title}</p>
                        <p className="text-muted-foreground mt-1 flex items-center gap-1 truncate text-xs">
                            <IconLink className="size-3 shrink-0" />
                            <span className="truncate">{source.url}</span>
                        </p>
                    </HoverCardContent>
                </HoverCard>
            ))}
        </div>
    );
}
