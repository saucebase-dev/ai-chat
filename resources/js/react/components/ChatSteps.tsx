import { useT } from '@saucebase/react/i18n';
import IconCheck from '~icons/heroicons/check-circle';
import IconError from '~icons/heroicons/exclamation-circle';
import IconBrain from '~icons/heroicons/light-bulb';
import { type Step, toolLabel } from '../../lib/tools';
import { ChatMarkdown } from './ChatMarkdown';
import { Spinner } from './ui/spinner';
import {
    Trace,
    TraceCollapsible,
    TraceCollapsibleContent,
    TraceCollapsibleTrigger,
    TraceIcon,
    TraceLine,
    TraceTitle,
} from './ui/trace';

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

/** A tool's line: spinning while it runs, red when it failed. */
function toolStatus(
    step: Step,
    streaming?: boolean,
): 'running' | 'error' | undefined {
    if (step.kind === 'reasoning') {
        return undefined;
    }

    if (step.state === 'failed') {
        return 'error';
    }

    return step.state === 'running' && streaming ? 'running' : undefined;
}

function ToolIcon({ status }: { status: 'running' | 'error' | undefined }) {
    if (status === 'running') {
        return <Spinner />;
    }

    return status === 'error' ? <IconError /> : <IconCheck />;
}

const hasInput = (input: unknown) =>
    input !== undefined &&
    !(Array.isArray(input) && input.length === 0) &&
    !(
        typeof input === 'object' &&
        input !== null &&
        Object.keys(input).length === 0
    );

/**
 * What the assistant did before answering: its reasoning and the tools it called, in
 * order, each line opening onto its detail.
 *
 * Reasoning is built on Trace, like shadcn's Reasoning: a plain "Thinking…" line until its
 * first words, then a closed line that opens onto the thought. Closed while it streams too:
 * a thought that opened, grew and closed again moved the reply under the reader and pulled
 * the view back up.
 */
export function ChatSteps({
    steps,
    streaming,
}: {
    steps: Step[];
    /** The reply is still coming: an unfinished line spins. */
    streaming?: boolean;
}) {
    const t = useT();

    if (!steps.length) {
        return null;
    }

    const thinking = (step: Step) =>
        step.kind === 'reasoning' && !!streaming && step.streaming;

    return (
        <Trace data-testid="chat-steps">
            {steps.map((step, index) =>
                // No words yet: nothing to open.
                step.kind === 'reasoning' && !step.text ? (
                    <TraceLine key={index} status="running">
                        <TraceIcon>
                            <IconBrain />
                        </TraceIcon>
                        <TraceTitle>{t('Thinking…')}</TraceTitle>
                    </TraceLine>
                ) : (
                    <TraceCollapsible key={index}>
                        <TraceCollapsibleTrigger>
                            {step.kind === 'reasoning' ? (
                                <TraceLine
                                    status={
                                        thinking(step) ? 'running' : undefined
                                    }
                                >
                                    <TraceIcon>
                                        <IconBrain />
                                    </TraceIcon>
                                    <TraceTitle>
                                        {thinking(step)
                                            ? t('Thinking…')
                                            : t('Thought')}
                                    </TraceTitle>
                                </TraceLine>
                            ) : (
                                <TraceLine status={toolStatus(step, streaming)}>
                                    <TraceIcon>
                                        <ToolIcon
                                            status={toolStatus(step, streaming)}
                                        />
                                    </TraceIcon>
                                    <TraceTitle>
                                        {t(toolLabel(step.name, step.state))}
                                    </TraceTitle>
                                </TraceLine>
                            )}
                        </TraceCollapsibleTrigger>
                        <TraceCollapsibleContent>
                            {step.kind === 'reasoning' ? (
                                // Markdown, like a reply: models write their thoughts with headings and bold.
                                <ChatMarkdown
                                    content={step.text}
                                    className="text-muted-foreground text-sm"
                                />
                            ) : (
                                <div className="flex flex-col gap-2 text-xs">
                                    {hasInput(step.input) && (
                                        <pre className="bg-muted overflow-x-auto rounded-md p-2 font-mono">
                                            {asJson(step.input)}
                                        </pre>
                                    )}
                                    {step.error ? (
                                        <p className="text-destructive">
                                            {step.error}
                                        </p>
                                    ) : (
                                        step.output !== undefined && (
                                            <pre className="bg-muted max-h-48 overflow-auto rounded-md p-2 font-mono">
                                                {asJson(step.output)}
                                            </pre>
                                        )
                                    )}
                                </div>
                            )}
                        </TraceCollapsibleContent>
                    </TraceCollapsible>
                ),
            )}
        </Trace>
    );
}
