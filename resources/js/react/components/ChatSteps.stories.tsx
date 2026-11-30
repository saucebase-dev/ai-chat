import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import { ChatSteps } from './ChatSteps';

/**
 * What the assistant did before answering: its thoughts and the tools it called, in order,
 * each line opening onto its detail. Closed while a reply streams, so it never moves.
 */
const meta = preview.meta({
    title: 'AiChat/ChatSteps',
    component: ChatSteps,
    args: { steps: [] },
    decorators: [
        (Story) => (
            <div className="max-w-xl p-6">
                <Story />
            </div>
        ),
    ],
});
export default meta;

/** The reply has started, and no words yet. */
export const Thinking = meta.story({
    args: {
        steps: [{ kind: 'reasoning', text: '', streaming: true }],
        streaming: true,
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Thinking…')).toBeVisible();
    },
});

/** A thought with words, still coming: closed, and says so. */
export const ThinkingWithWords = meta.story({
    args: {
        steps: [
            {
                kind: 'reasoning',
                text: '**Planning** the answer…',
                streaming: true,
            },
        ],
        streaming: true,
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Thinking…')).toBeVisible();
        await expect(canvas.queryByText('Planning')).toBeNull();
    },
});

/** A finished thought opens onto its words, as markdown. */
export const Thought = meta.story({
    args: {
        steps: [
            {
                kind: 'reasoning',
                text: '**Planning**: check the allowance first.',
                streaming: false,
            },
        ],
    },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByText('Thought'));
        await expect(canvas.getByText('Planning')).toBeVisible();
    },
});

/** A tool still running, while the reply streams. */
export const ToolRunning = meta.story({
    args: {
        steps: [
            {
                kind: 'tool',
                name: 'generate_image',
                state: 'running',
                input: { prompt: 'A lighthouse' },
            },
        ],
        streaming: true,
    },
});

/** A tool that answered: its input and output under the line. */
export const ToolDone = meta.story({
    args: {
        steps: [
            {
                kind: 'tool',
                name: 'about_my_account',
                state: 'done',
                input: {},
                output: '{"plan": "Pro"}',
            },
        ],
    },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByText('Looked up your account'));
        await expect(canvas.getByText(/"plan": "Pro"/)).toBeVisible();
    },
});

/** A tool that failed: in red, with the error. */
export const ToolFailed = meta.story({
    args: {
        steps: [
            {
                kind: 'tool',
                name: 'check_weather',
                state: 'failed',
                input: { city: 'Lisbon' },
                error: 'No such tool.',
            },
        ],
    },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByText(/check_weather|weather/i));
        await expect(canvas.getByText('No such tool.')).toBeVisible();
    },
});
