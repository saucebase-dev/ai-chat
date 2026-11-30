/**
 * WebMCP: tools the page offers the visitor's own browser agent. They run in
 * the page, inside the user's session, so there are no tokens and no second
 * auth surface. https://github.com/webmachinelearning/webmcp
 */
export interface WebMcpTool {
    name: string;
    description: string;
    inputSchema: { type: 'object'; properties?: Record<string, unknown>; required?: string[] };
    readOnly?: boolean;
    execute: (args: Record<string, unknown>) => unknown;
}

interface ModelContext {
    registerTool(
        tool: {
            name: string;
            description: string;
            inputSchema: object;
            annotations?: Record<string, boolean>;
            execute: (args: Record<string, unknown>) => Promise<unknown>;
        },
        options?: { signal?: AbortSignal },
    ): Promise<void>;
}

let offered: WebMcpTool[] = [];
const listeners = new Set<() => void>();

function offer(tools: WebMcpTool[]): void {
    offered = tools;
    listeners.forEach((listener) => listener());
}

/**
 * What the open page offers, listed by the WebMCP panel even where the browser can't call it
 * yet. The same list until the offer changes, so React's useSyncExternalStore can read it.
 */
export const offeredTools = (): WebMcpTool[] => offered;

/** Called on every change of the offer; returns the unsubscribe. Plain JavaScript, so both stacks read it. */
export function onOfferedToolsChange(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** Whether this browser can hand the tools to an agent. */
export const webMcpSupported = typeof document !== 'undefined' && 'modelContext' in document;

/** The protocol wants `{ content: [...] }`; tools return plain values. */
function toContent(result: unknown): unknown {
    if (result && typeof result === 'object' && 'content' in result) {
        return result;
    }

    return { content: [{ type: 'text', text: typeof result === 'string' ? result : JSON.stringify(result ?? null) }] };
}

/**
 * Offer the tools until the returned function is called. A browser without
 * WebMCP gets nothing. Chrome has no unregister: aborting the signal a tool
 * was registered with is how it is withdrawn.
 */
export function registerWebMcpTools(
    tools: WebMcpTool[],
    target: { modelContext?: ModelContext } = globalThis.document as { modelContext?: ModelContext },
): () => void {
    const context = target?.modelContext;

    offer([...offered, ...tools]);
    const withdraw = () => offer(offered.filter((tool) => !tools.includes(tool)));

    if (!context) {
        return withdraw;
    }

    const controller = new AbortController();

    for (const tool of tools) {
        context
            .registerTool(
                {
                    name: tool.name,
                    description: tool.description,
                    inputSchema: tool.inputSchema,
                    annotations: { readOnlyHint: tool.readOnly === true },
                    execute: async (args) => toContent(await tool.execute(args ?? {})),
                },
                { signal: controller.signal },
            )
            // Aborting rejects the registration: that is the withdrawal, not a failure.
            .catch((error: Error) => {
                if (error?.name !== 'AbortError') {
                    console.error(`WebMCP: failed to register "${tool.name}"`, error);
                }
            });
    }

    return () => {
        controller.abort();
        withdraw();
    };
}
