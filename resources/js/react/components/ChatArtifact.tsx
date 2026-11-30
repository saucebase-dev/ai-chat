import { useT } from '@saucebase/react/i18n';
import IconDownload from '~icons/heroicons/arrow-down-tray';
import IconClose from '~icons/heroicons/x-mark';
import { useHighlightedCode } from '../hooks/use-highlighted-code';
import type { Artifact } from './artifact';
import { Button } from './ui/button';
import {
    CodeBlock,
    CodeBlockActions,
    CodeBlockContent,
    CodeBlockCopyButton,
    CodeBlockHeader,
    CodeBlockLine,
    CodeBlockTitle,
} from './ui/code-block';

/**
 * A long code block or an image, opened beside the chat: a column on wide screens, the
 * whole screen on phones.
 */
export function ChatArtifact({
    artifact,
    onClose,
}: {
    artifact: Artifact;
    onClose: () => void;
}) {
    const t = useT();
    const lines = useHighlightedCode(
        artifact.kind === 'code' ? artifact.code : '',
        artifact.kind === 'code' ? artifact.language : 'text',
    );

    return (
        <aside
            className="bg-background fixed inset-0 z-50 flex min-h-0 flex-col lg:static lg:z-auto lg:w-[45%] lg:border-l"
            aria-label={t('Artifact')}
            data-testid="chat-artifact"
        >
            <header className="flex items-center gap-2 border-b px-4 py-2">
                <h2 className="min-w-0 flex-1 truncate text-sm font-medium">
                    {artifact.title}
                </h2>
                {artifact.kind === 'image' && (
                    <Button
                        asChild
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('Download image')}
                    >
                        <a href={artifact.url} download>
                            <IconDownload />
                        </a>
                    </Button>
                )}
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label={t('Close')}
                    data-testid="chat-artifact-close"
                    onClick={onClose}
                >
                    <IconClose />
                </Button>
            </header>

            <div className="min-h-0 flex-1 overflow-auto p-4">
                {artifact.kind === 'code' ? (
                    <CodeBlock className="h-full">
                        <CodeBlockHeader>
                            <CodeBlockTitle>{artifact.language}</CodeBlockTitle>
                            <CodeBlockActions>
                                <CodeBlockCopyButton
                                    value={artifact.code}
                                    aria-label={t('Copy code')}
                                />
                            </CodeBlockActions>
                        </CodeBlockHeader>
                        <CodeBlockContent
                            lineNumbers
                            className="min-h-0 flex-1"
                        >
                            {lines.map((line, index) => (
                                <CodeBlockLine key={index}>
                                    {line}
                                </CodeBlockLine>
                            ))}
                        </CodeBlockContent>
                    </CodeBlock>
                ) : (
                    <img
                        src={artifact.url}
                        alt={artifact.title}
                        className="mx-auto max-h-full rounded-lg"
                    />
                )}
            </div>
        </aside>
    );
}
