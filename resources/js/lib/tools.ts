/**
 * What each tool reads as in a reply's steps. Adding a tool is one entry here;
 * a tool without one still shows, under its own name.
 */
export const TOOL_LABELS: Record<string, { running: string; done: string; failed: string }> = {
    about_my_account: {
        running: 'Looking up your account',
        done: 'Looked up your account',
        failed: 'Could not read your account',
    },
    generate_image: {
        running: 'Creating an image',
        done: 'Created an image',
        failed: 'Could not create the image',
    },
};

export function toolLabel(name: string, state: 'running' | 'done' | 'failed'): string {
    return TOOL_LABELS[name]?.[state] ?? name.replaceAll('_', ' ');
}

export interface GeneratedImage {
    url: string;
    prompt: string;
}

/** The images a reply generated, read from its generate_image results. */
export function imagesIn(parts: { type: string; state?: string; output?: unknown }[]): GeneratedImage[] {
    return parts.flatMap((part) => {
        if (part.type !== 'tool-generate_image' || part.state !== 'output-available') {
            return [];
        }

        try {
            const image = JSON.parse(String(part.output)) as Partial<GeneratedImage>;

            return image.url ? [{ url: image.url, prompt: image.prompt ?? '' }] : [];
        } catch {
            // A prose answer ("No image was described…") is not an image.
            return [];
        }
    });
}

export type Step =
    | { kind: 'reasoning'; text: string; streaming: boolean }
    | {
          kind: 'tool';
          name: string;
          state: 'running' | 'done' | 'failed';
          input?: unknown;
          output?: unknown;
          error?: string;
      };

const STATES: Record<string, 'done' | 'failed'> = {
    'output-available': 'done',
    'output-error': 'failed',
};

type Part = {
    type: string;
    text?: string;
    state?: string;
    input?: unknown;
    output?: unknown;
    errorText?: string;
};

/** What a reply did before answering, in the order it streamed: reasoning and tool calls. */
export function stepsIn(parts: Part[]): Step[] {
    return parts.flatMap((part): Step[] => {
        if (part.type === 'reasoning') {
            return part.text?.trim()
                ? [
                      {
                          kind: 'reasoning',
                          text: part.text,
                          streaming: part.state === 'streaming',
                      },
                  ]
                : [];
        }

        if (part.type.startsWith('tool-')) {
            const step: Step = {
                kind: 'tool',
                name: part.type.slice(5),
                state: STATES[part.state ?? ''] ?? 'running',
            };

            return [
                {
                    ...step,
                    ...('input' in part && { input: part.input }),
                    ...('output' in part && { output: part.output }),
                    ...(part.errorText !== undefined && {
                        error: part.errorText,
                    }),
                },
            ];
        }

        return [];
    });
}

export interface Source {
    url: string;
    title: string;
}

/** The links a reply cited (web search), once each, in the order they came. */
export function sourcesIn(parts: { type: string; url?: string; title?: string }[]): Source[] {
    const seen = new Map<string, Source>();

    for (const part of parts) {
        if (part.type === 'source-url' && part.url && !seen.has(part.url)) {
            seen.set(part.url, {
                url: part.url,
                title: part.title || hostOf(part.url),
            });
        }
    }

    return [...seen.values()];
}

function hostOf(url: string): string {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}

/**
 * Sent, and the reply shows nothing yet: the stream opens with an empty step and
 * empty parts before the first words, so the request status alone would blink the placeholder.
 */
export function waitingForReply(status: string, messages: { role: string; parts: { type: string; text?: string }[] }[]): boolean {
    const reply = messages.at(-1);
    // Text and reasoning show nothing until their first words arrive.
    const shown =
        reply?.role === 'assistant' &&
        reply.parts.some((part) => part.type !== 'step-start' && (part.text === undefined || part.text.trim() !== ''));

    return status === 'submitted' || (status === 'streaming' && !shown);
}
