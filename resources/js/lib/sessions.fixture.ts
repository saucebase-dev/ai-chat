import type { Session } from './sessions';

const ago = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();

/** A user's chats across the date groups, one pinned: the stories' `chat.sessions`. */
export const sessions: Session[] = [
    { id: 'pinned-1', title: 'Launch checklist', updated_at: ago(60 * 24 * 20), pinned_at: ago(60) },
    { id: 'today-1', title: 'Plan a trip to Lisbon', updated_at: ago(5), pinned_at: null },
    { id: 'today-2', title: 'Tax questions', updated_at: ago(90), pinned_at: null },
    { id: 'yesterday-1', title: 'Banner ideas', updated_at: ago(60 * 26), pinned_at: null },
    { id: 'older-1', title: 'Pricing page copy', updated_at: ago(60 * 24 * 12), pinned_at: null },
];
