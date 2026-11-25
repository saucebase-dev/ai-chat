import { describe, expect, it } from 'vitest';
import { imagesIn, toolLabel } from './tools';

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
