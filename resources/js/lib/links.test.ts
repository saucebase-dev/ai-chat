import { describe, expect, it } from 'vitest';
import { isOwnLink } from './links';

describe('isOwnLink', () => {
    const origin = 'https://app.test';

    it('trusts links to this app', () => {
        expect(isOwnLink('https://app.test/lists/2', origin)).toBe(true);
        expect(isOwnLink('/lists/2', origin)).toBe(true);
        expect(isOwnLink('#settings/shopping', origin)).toBe(true);
    });

    it('does not trust anything else', () => {
        expect(isOwnLink('https://shop.example/item', origin)).toBe(false);
        expect(isOwnLink('http://app.test/lists/2', origin)).toBe(false);
        expect(isOwnLink('https://app.test.evil.example/', origin)).toBe(false);
        expect(isOwnLink('javascript:alert(1)', origin)).toBe(false);
        expect(isOwnLink('http://[bad', origin)).toBe(false);
    });
});
