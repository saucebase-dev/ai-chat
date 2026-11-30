/** This month's messages against the plan's limit; null when the plan sets none. */
export interface Usage {
    used: number;
    limit: number;
    /** Billing's plans page, when billing is installed. */
    upgrade_url: string | null;
}

/** The counter shows from this share of the allowance: below it, it would only add pressure. */
const SHOW_FROM = 0.8;

export function usageState(usage: Usage | null): 'hidden' | 'counting' | 'reached' {
    if (!usage) {
        return 'hidden';
    }

    if (usage.used >= usage.limit) {
        return 'reached';
    }

    return usage.used >= Math.ceil(usage.limit * SHOW_FROM) ? 'counting' : 'hidden';
}
