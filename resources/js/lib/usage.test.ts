import { describe, expect, it } from 'vitest';
import { usageState } from './usage';

const usage = (used: number, limit = 50) => ({ used, limit, upgrade_url: '/pricing' });

describe('usageState', () => {
    it('is hidden without a limit and below 80% of it', () => {
        expect(usageState(null)).toBe('hidden');
        expect(usageState(usage(39))).toBe('hidden');
    });

    it('counts from 80% of the limit', () => {
        expect(usageState(usage(40))).toBe('counting');
        expect(usageState(usage(49))).toBe('counting');
        expect(usageState(usage(4, 5))).toBe('counting');
    });

    it('is reached at the limit, and past it', () => {
        expect(usageState(usage(50))).toBe('reached');
        expect(usageState(usage(51))).toBe('reached');
    });
});
