import { afterEach, describe, expect, it, vi } from 'vitest';
import { readStored, subscribeStored, writeStored } from './stored';

function storage(failWrites = false) {
    const items = new Map<string, string>();

    return {
        getItem: (key: string) => items.get(key) ?? null,
        setItem: (key: string, value: string) => {
            if (failWrites) {
                throw new Error('QuotaExceededError');
            }

            items.set(key, value);
        },
    };
}

describe('stored values', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('keeps a value in localStorage', () => {
        vi.stubGlobal('localStorage', storage());

        writeStored('ai-chat:test-kept', '320');

        expect(readStored('ai-chat:test-kept')).toBe('320');
    });

    // Private mode or a full quota: the change still holds for this page.
    it('holds a value it could not store for the rest of the page', () => {
        vi.stubGlobal('localStorage', storage(true));

        writeStored('ai-chat:test-refused', '320');

        expect(readStored('ai-chat:test-refused')).toBe('320');
    });

    it('tells subscribers about a write', () => {
        vi.stubGlobal('localStorage', storage());
        vi.stubGlobal('window', { addEventListener: vi.fn(), removeEventListener: vi.fn() });
        const listener = vi.fn();
        const stop = subscribeStored(listener);

        writeStored('ai-chat:test-told', '1');
        stop();
        writeStored('ai-chat:test-told', '2');

        expect(listener).toHaveBeenCalledTimes(1);
    });
});
