import preview from '@/.storybook/preview';
import { SidebarProvider } from '@/components/ui/sidebar';
import { expect, screen } from 'storybook/test';
import { registerWebMcpTools, type WebMcpTool } from '../../lib/webmcp';
import { WebMcpMenuItem } from './WebMcpMenuItem';

const tools: WebMcpTool[] = [
    {
        name: 'list_chats',
        description: "The user's chats and which one is open.",
        inputSchema: { type: 'object' },
        readOnly: true,
        execute: () => [],
    },
    {
        name: 'ask_assistant',
        description: 'Asks the assistant and returns its reply.',
        inputSchema: { type: 'object' },
        execute: () => '',
    },
];

/**
 * What the visitor's own browser agent can do on the page, in the sidebar's foot, while a page
 * offers WebMCP tools (beta, turned on in the admin). In a browser without WebMCP it says so,
 * with the two steps to turn it on.
 */
const meta = preview.meta({
    title: 'AiChat/WebMcpMenuItem',
    component: WebMcpMenuItem,
    decorators: [
        (Story) => (
            <SidebarProvider className="min-h-0 w-64 p-2">
                <Story />
            </SidebarProvider>
        ),
    ],
});
export default meta;

/** Tools offered, in a browser without WebMCP: the steps to turn it on. */
export const Offered = meta.story({
    // Offered while the story runs; the returned withdraw cleans up after it.
    beforeEach: () => registerWebMcpTools(tools, {}),
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(
            canvas.getByRole('button', { name: 'WebMCP is available' }),
        );
        // The dialog renders outside the story, in a portal.
        const dialog = await screen.findByRole('dialog');
        await expect(dialog).toHaveTextContent('list_chats');
        await expect(dialog).toHaveTextContent(
            'chrome://flags/#enable-webmcp-testing',
        );
    },
});

/** No page offering tools: nothing. */
export const NothingOffered = meta.story({
    play: async ({ canvasElement }) => {
        await expect(
            canvasElement.querySelector('[data-testid="webmcp-menu"]'),
        ).toBeNull();
    },
});
