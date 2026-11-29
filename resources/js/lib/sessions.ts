export interface Session {
    id: string;
    title: string;
    updated_at: string;
    pinned_at?: string | null;
}

/** The shared `chat.sessions`: pinned chats and the newest others; `has_more` when older ones aren't listed. */
export interface SessionList {
    data: Session[];
    has_more: boolean;
}

const GROUPS: { label: string; days: number }[] = [
    { label: 'Today', days: 0 },
    { label: 'Yesterday', days: 1 },
    { label: 'Previous 7 days', days: 7 },
    { label: 'Previous 30 days', days: 30 },
    { label: 'Older', days: Infinity },
];

/** Whole calendar days between two dates, in the browser's time zone. */
function daysBetween(from: Date, to: Date): number {
    const midnight = (date: Date) => new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();

    return Math.round((midnight(to) - midnight(from)) / 86_400_000);
}

/**
 * The sidebar's chats under date headings, in the order given (newest first), empty headings left out.
 * Pinned chats come first, under Pinned, whatever their age.
 */
export function groupSessions(sessions: Session[], now: Date = new Date()): { label: string; sessions: Session[] }[] {
    const pinned = { label: 'Pinned', sessions: [] as Session[] };
    const groups = GROUPS.map((group) => ({ label: group.label, sessions: [] as Session[] }));

    for (const session of sessions) {
        if (session.pinned_at) {
            pinned.sessions.push(session);
            continue;
        }

        const age = daysBetween(new Date(session.updated_at), now);

        groups[GROUPS.findIndex((group) => age <= group.days)].sessions.push(session);
    }

    return [pinned, ...groups].filter((group) => group.sessions.length > 0);
}
