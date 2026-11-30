import { describe, expect, it, vi } from 'vitest';
import { chatTools, type ChatToolsContext } from './chatTools';
import { offeredTools, onOfferedToolsChange, registerWebMcpTools, type WebMcpTool } from './webmcp';

function context(overrides: Partial<ChatToolsContext> = {}): ChatToolsContext {
    return {
        conversationId: () => 'c1',
        sessions: () => [
            { id: 'c1', title: 'Launch email' },
            { id: 'c2', title: 'Queues' },
        ],
        messages: () => [
            { role: 'user', text: 'one' },
            { role: 'assistant', text: 'two' },
            { role: 'user', text: 'three' },
        ],
        send: vi.fn(async () => {}),
        open: vi.fn(),
        ...overrides,
    };
}

function tool(ctx: ChatToolsContext, name: string): WebMcpTool {
    const found = chatTools(ctx).find((candidate) => candidate.name === name);

    if (!found) {
        throw new Error(`no tool ${name}`);
    }

    return found;
}

describe('chatTools', () => {
    it('lists the sessions and which one is open', async () => {
        const ctx = context();

        expect(await tool(ctx, 'list_chat_sessions').execute({})).toEqual({ current: 'c1', sessions: ctx.sessions() });
    });

    it('opens only a session the user has', async () => {
        const ctx = context();

        expect(await tool(ctx, 'open_chat_session').execute({ session_id: 'nope' })).toContain('No such session');
        expect(ctx.open).not.toHaveBeenCalled();

        await tool(ctx, 'open_chat_session').execute({ session_id: 'c2' });
        expect(ctx.open).toHaveBeenCalledWith('c2');
    });

    it('reads the most recent messages, up to the limit', async () => {
        const result = (await tool(context(), 'read_current_chat').execute({ limit: 2 })) as { messages: unknown[] };

        expect(result.messages).toEqual([
            { role: 'assistant', text: 'two' },
            { role: 'user', text: 'three' },
        ]);
    });

    it('asks the assistant and returns its reply', async () => {
        const ctx = context({ messages: () => [{ role: 'assistant', text: 'Hello back' }] });

        expect(await tool(ctx, 'ask_this_assistant').execute({ message: '  ' })).toContain('non-empty');
        expect(ctx.send).not.toHaveBeenCalled();

        expect(await tool(ctx, 'ask_this_assistant').execute({ message: 'Hello' })).toEqual({ conversation_id: 'c1', reply: 'Hello back' });
        expect(ctx.send).toHaveBeenCalledWith('Hello');
    });
});

describe('registerWebMcpTools', () => {
    const tools = chatTools(context());

    it('does nothing where the browser has no WebMCP', () => {
        expect(() => registerWebMcpTools(tools, {})()).not.toThrow();
    });

    it('lists what the page offers until withdrawn, with or without WebMCP, so the panel can show it', () => {
        const withdraw = registerWebMcpTools(tools, {});

        expect(offeredTools().map((offered) => offered.name)).toEqual(tools.map((offered) => offered.name));

        withdraw();
        expect(offeredTools()).toEqual([]);
    });

    // Plain JavaScript, so both stacks read it: React through useSyncExternalStore, Vue through a ref.
    it('tells listeners when the offer changes, and keeps one list between changes', () => {
        const listener = vi.fn();
        const stop = onOfferedToolsChange(listener);

        const withdraw = registerWebMcpTools(tools, {});
        expect(listener).toHaveBeenCalledTimes(1);
        expect(offeredTools()).toBe(offeredTools());

        withdraw();
        expect(listener).toHaveBeenCalledTimes(2);

        stop();
        registerWebMcpTools(tools, {})();
        expect(listener).toHaveBeenCalledTimes(2);
    });

    it('registers every tool and withdraws them all together', () => {
        const signals: AbortSignal[] = [];
        const registerTool = vi.fn((_tool: unknown, options?: { signal?: AbortSignal }) => {
            signals.push(options!.signal!);

            return Promise.resolve();
        });

        const unregister = registerWebMcpTools(tools, { modelContext: { registerTool } });

        expect(registerTool).toHaveBeenCalledTimes(tools.length);
        expect(signals.every((signal) => !signal.aborted)).toBe(true);

        unregister();
        expect(signals.every((signal) => signal.aborted)).toBe(true);
    });

    it('wraps a plain result in the content the protocol expects', async () => {
        let execute: ((args: Record<string, unknown>) => Promise<unknown>) | undefined;
        const registerTool = vi.fn((definition: { execute: typeof execute }) => {
            execute ??= definition.execute;

            return Promise.resolve();
        });

        registerWebMcpTools([{ name: 't', description: 'd', inputSchema: { type: 'object' }, execute: () => ({ ok: true }) }], {
            modelContext: { registerTool },
        });

        expect(await execute!({})).toEqual({ content: [{ type: 'text', text: '{"ok":true}' }] });
    });
});
