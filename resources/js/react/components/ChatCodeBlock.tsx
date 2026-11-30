import { useT } from '@saucebase/react/i18n';
import IconExpand from '~icons/heroicons/arrows-pointing-out';
import { useHighlightedCode } from '../hooks/use-highlighted-code';
import { ARTIFACT_MIN_LINES, useOpenArtifact } from './artifact';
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
 * A fenced code block in a reply, highlighted as it streams, with copy; a long
 * one also opens in the side panel.
 */
export function ChatCodeBlock({
    language,
    code,
}: {
    language: string;
    code: string;
}) {
    const t = useT();
    const lines = useHighlightedCode(code, language);
    const openArtifact = useOpenArtifact();
    const long = code.split('\n').length >= ARTIFACT_MIN_LINES;

    return (
        <CodeBlock className="not-prose my-3" data-testid="chat-code">
            <CodeBlockHeader>
                <CodeBlockTitle>{language}</CodeBlockTitle>
                <CodeBlockActions>
                    {openArtifact && long && (
                        <Button
                            variant="ghost"
                            size="icon-xs"
                            aria-label={t('Open in panel')}
                            data-testid="chat-code-open"
                            onClick={() =>
                                openArtifact({
                                    kind: 'code',
                                    title: language,
                                    language,
                                    code,
                                })
                            }
                        >
                            <IconExpand />
                        </Button>
                    )}
                    <CodeBlockCopyButton
                        value={code}
                        aria-label={t('Copy code')}
                    />
                </CodeBlockActions>
            </CodeBlockHeader>
            <CodeBlockContent
                className={long && openArtifact ? 'max-h-96' : undefined}
            >
                {lines.map((line, index) => (
                    <CodeBlockLine key={index}>{line}</CodeBlockLine>
                ))}
            </CodeBlockContent>
        </CodeBlock>
    );
}
