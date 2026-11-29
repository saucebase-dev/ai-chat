import { describe, expect, it } from 'vitest';
import { groupSessions } from './sessions';

const now = new Date('2026-11-28T15:00:00');
const at = (iso: string, id = iso) => ({ id, title: id, updated_at: iso });

describe('groupSessions', () => {
    it('groups newest first under Today, Yesterday, Previous 7 days, Previous 30 days and Older', () => {
        const groups = groupSessions(
            [
                at('2026-11-28T09:00:00', 'today'),
                at('2026-11-27T23:59:00', 'yesterday'),
                at('2026-11-23T10:00:00', 'week'),
                at('2026-11-05T10:00:00', 'month'),
                at('2026-01-01T10:00:00', 'older'),
            ],
            now,
        );

        expect(groups.map((group) => [group.label, group.sessions.map((session) => session.id)])).toEqual([
            ['Today', ['today']],
            ['Yesterday', ['yesterday']],
            ['Previous 7 days', ['week']],
            ['Previous 30 days', ['month']],
            ['Older', ['older']],
        ]);
    });

    it('leaves out empty groups and keeps the order it was given', () => {
        const groups = groupSessions([at('2026-11-28T14:00:00', 'b'), at('2026-11-28T08:00:00', 'a')], now);

        expect(groups).toEqual([{ label: 'Today', sessions: [at('2026-11-28T14:00:00', 'b'), at('2026-11-28T08:00:00', 'a')] }]);
    });

    it('counts calendar days, not 24 hours', () => {
        const lateNight = groupSessions([at('2026-11-27T22:00:00')], new Date('2026-11-28T01:00:00'));

        expect(lateNight[0].label).toBe('Yesterday');
    });

    it('puts pinned chats first, under Pinned, whatever their age', () => {
        const pinned = { ...at('2026-01-01T10:00:00', 'old-pinned'), pinned_at: '2026-11-28T10:00:00' };
        const groups = groupSessions([at('2026-11-28T09:00:00', 'today'), pinned], now);

        expect(groups.map((group) => [group.label, group.sessions.map((session) => session.id)])).toEqual([
            ['Pinned', ['old-pinned']],
            ['Today', ['today']],
        ]);
    });
});
