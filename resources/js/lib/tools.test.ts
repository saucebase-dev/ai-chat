import { describe, expect, it } from 'vitest';
import sources from '../../demos/sources.json';
import steps from '../../demos/steps.json';
import toolError from '../../demos/tool_error.json';
import { imagesIn, sourcesIn, stepsIn, toolLabel, waitingForReply } from './tools';

/** A demo's reply: the parts of its last assistant message. */
const reply = (demo: { messages: { role: string; parts: { type: string }[] }[] }) =>
    demo.messages.filter((message) => message.role === 'assistant').at(-1)!.parts;

describe('imagesIn', () => {
    it('reads finished generate_image results and skips the rest', () => {
        const parts = [
            {
                type: 'tool-generate_image',
                state: 'output-available',
                output: JSON.stringify({ url: '/a.png', prompt: 'A kite' }),
            },
            { type: 'tool-generate_image', state: 'input-available' },
            {
                type: 'tool-generate_image',
                state: 'output-available',
                output: 'No image was described, so none was generated.',
            },
            {
                type: 'tool-about_my_account',
                state: 'output-available',
                output: '{}',
            },
        ];

        expect(imagesIn(parts)).toEqual([{ url: '/a.png', prompt: 'A kite' }]);
    });
});

describe('toolLabel', () => {
    it('falls back to the tool name', () => {
        expect(toolLabel('generate_image', 'done')).toBe('Created an image');
        expect(toolLabel('web_search', 'running')).toBe('web search');
    });
});

describe('stepsIn', () => {
    it('lists a finished real tool call (input arrives as [] from PHP)', () => {
        const parts = [
            { type: 'step-start' },
            {
                type: 'tool-about_my_account',
                toolCallId: 'fc_1',
                state: 'output-available',
                input: [],
                output: '{"name":"Chef"}',
            },
            { type: 'step-start' },
            { type: 'text', text: 'Your name is Chef.', state: 'done' },
        ];

        expect(stepsIn(parts)).toEqual([
            {
                kind: 'tool',
                name: 'about_my_account',
                state: 'done',
                input: [],
                output: '{"name":"Chef"}',
            },
        ]);
    });

    it('keeps reasoning with text and drops empty reasoning', () => {
        expect(
            stepsIn([
                { type: 'reasoning', text: 'Thinking.' },
                { type: 'reasoning', text: '  ' },
            ]),
        ).toEqual([{ kind: 'reasoning', text: 'Thinking.', streaming: false }]);
    });

    it('marks reasoning that is still streaming', () => {
        expect(stepsIn([{ type: 'reasoning', text: 'Thinking', state: 'streaming' }])).toEqual([
            { kind: 'reasoning', text: 'Thinking', streaming: true },
        ]);
    });

    it('reads a multi-step reply in order, tools with their input and output', () => {
        const list = stepsIn(reply(steps));

        expect(list.map((step) => step.kind)).toEqual(['reasoning', 'tool', 'reasoning', 'tool']);
        expect(list[3]).toMatchObject({
            kind: 'tool',
            name: 'generate_image',
            state: 'done',
            input: { prompt: 'A wide banner of a calm sea' },
        });
    });

    it('keeps a failed tool call with its error', () => {
        expect(stepsIn(reply(toolError))[0]).toMatchObject({
            kind: 'tool',
            name: 'check_weather',
            state: 'failed',
            error: "Tool 'check_weather' does not exist.",
        });
    });
});

describe('sourcesIn', () => {
    it('lists the links a reply cited, once each', () => {
        const parts = [...reply(sources), reply(sources)[1]];

        expect(sourcesIn(parts)).toEqual([
            {
                url: 'https://laravel.com/docs/13.x/releases',
                title: 'Release Notes - Laravel 13.x',
            },
            {
                url: 'https://laravel.com/docs/13.x/upgrade',
                title: 'Upgrade Guide - Laravel 13.x',
            },
            {
                url: 'https://laravel-news.com/laravel-13',
                title: 'Laravel 13 is now released - Laravel News',
            },
        ]);
    });

    it('names a link without a title by its host', () => {
        expect(sourcesIn([{ type: 'source-url', url: 'https://www.example.com/a/b' }])).toEqual([
            { url: 'https://www.example.com/a/b', title: 'example.com' },
        ]);
    });
});

describe('waitingForReply', () => {
    const user = { role: 'user', parts: [{ type: 'text', text: 'Hi' }] };

    it('waits from the send until the reply shows something', () => {
        expect(waitingForReply('submitted', [user])).toBe(true);
        expect(waitingForReply('streaming', [user])).toBe(true);
        expect(waitingForReply('streaming', [user, { role: 'assistant', parts: [] }])).toBe(true);
        expect(waitingForReply('streaming', [user, { role: 'assistant', parts: [{ type: 'step-start' }] }])).toBe(true);
        expect(
            waitingForReply('streaming', [
                user,
                {
                    role: 'assistant',
                    parts: [{ type: 'step-start' }, { type: 'reasoning', text: '' }],
                },
            ]),
        ).toBe(true);
        expect(waitingForReply('streaming', [user, { role: 'assistant', parts: [{ type: 'text', text: ' ' }] }])).toBe(true);
    });

    it('stops once a part shows, or the chat is idle', () => {
        expect(
            waitingForReply('streaming', [
                user,
                {
                    role: 'assistant',
                    parts: [{ type: 'step-start' }, { type: 'reasoning', text: 'Hmm' }],
                },
            ]),
        ).toBe(false);
        expect(waitingForReply('streaming', [user, { role: 'assistant', parts: [{ type: 'tool-generate_image' }] }])).toBe(false);
        expect(waitingForReply('ready', [user, { role: 'assistant', parts: [] }])).toBe(false);
    });
});
