import { describe, expect, it } from 'vitest';
import { imagesIn, stepsIn, toolLabel } from './tools';

describe('imagesIn', () => {
    it('reads finished generate_image results and skips the rest', () => {
        const parts = [
            { type: 'tool-generate_image', state: 'output-available', output: JSON.stringify({ url: '/a.png', prompt: 'A kite' }) },
            { type: 'tool-generate_image', state: 'input-available' },
            { type: 'tool-generate_image', state: 'output-available', output: 'No image was described, so none was generated.' },
            { type: 'tool-about_my_account', state: 'output-available', output: '{}' },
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
            { type: 'tool-about_my_account', toolCallId: 'fc_1', state: 'output-available', input: [], output: '{"name":"Chef"}' },
            { type: 'step-start' },
            { type: 'text', text: 'Your name is Chef.', state: 'done' },
        ];

        expect(stepsIn(parts)).toEqual([{ kind: 'tool', name: 'about_my_account', state: 'done' }]);
    });

    it('keeps reasoning with text and drops empty reasoning', () => {
        expect(stepsIn([{ type: 'reasoning', text: 'Thinking.' }, { type: 'reasoning', text: '  ' }])).toEqual([{ kind: 'reasoning', text: 'Thinking.' }]);
    });
});
