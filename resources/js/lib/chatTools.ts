import type { WebMcpTool } from './webmcp';

/** What the tools need from the chat page, read when a tool runs, never captured. */
export interface ChatToolsContext {
    conversationId: () => string | null;
    sessions: () => { id: string; title: string }[];
    messages: () => { role: string; text: string }[];
    /** Resolves once the reply has finished streaming. */
    send: (text: string) => Promise<void>;
    open: (id: string) => void;
}

/** The chat page's WebMCP tools. Adding one is one more entry here. */
export function chatTools(chat: ChatToolsContext): WebMcpTool[] {
    return [
        {
            name: 'ask_this_assistant',
            description:
                "Ask this site's assistant and wait for its full reply. It can read the user's account, search the web and create images.",
            inputSchema: {
                type: 'object',
                properties: { message: { type: 'string', description: 'The question to put to the assistant.' } },
                required: ['message'],
            },
            execute: async (args) => {
                const text = String(args.message ?? '').trim();

                if (!text) {
                    return 'A non-empty message is required.';
                }

                await chat.send(text);

                return { conversation_id: chat.conversationId(), reply: chat.messages().at(-1)?.text ?? '' };
            },
        },
        {
            name: 'read_current_chat',
            description: 'Transcript of the conversation on screen, most recent last.',
            inputSchema: {
                type: 'object',
                properties: { limit: { type: 'integer', description: 'How many of the most recent messages to return. Default 20.' } },
            },
            readOnly: true,
            execute: (args) => ({
                conversation_id: chat.conversationId(),
                messages: chat.messages().slice(-Math.max(1, Number(args.limit) || 20)),
            }),
        },
        {
            name: 'list_chat_sessions',
            description: 'Saved conversations, newest first. Returns ids for open_chat_session.',
            inputSchema: { type: 'object', properties: {} },
            readOnly: true,
            execute: () => ({ current: chat.conversationId(), sessions: chat.sessions() }),
        },
        {
            name: 'open_chat_session',
            description: 'Switch the page to a saved conversation. Ids come from list_chat_sessions.',
            inputSchema: {
                type: 'object',
                properties: { session_id: { type: 'string', description: 'Id from list_chat_sessions.' } },
                required: ['session_id'],
            },
            execute: (args) => {
                const id = String(args.session_id);

                if (!chat.sessions().some((session) => session.id === id)) {
                    return `No such session: ${id}. Call list_chat_sessions first.`;
                }

                chat.open(id);

                return `Opened session ${id}.`;
            },
        },
    ];
}
