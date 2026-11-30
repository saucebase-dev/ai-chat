/**
 * Values kept in localStorage (as strings), with a store's subscribe for React's
 * useSyncExternalStore. A value the browser refuses to store (private mode, a full quota)
 * is held in memory instead, so the change still holds for the rest of the page.
 */
const refused = new Map<string, string>();
const listeners = new Set<() => void>();

export function readStored(key: string): string | null {
    if (refused.has(key)) {
        return refused.get(key) ?? null;
    }

    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

export function writeStored(key: string, value: string): void {
    try {
        localStorage.setItem(key, value);
        refused.delete(key);
    } catch {
        refused.set(key, value);
    }

    listeners.forEach((listener) => listener());
}

/** Writes here, and in other tabs (the `storage` event). Returns the unsubscribe. */
export function subscribeStored(listener: () => void): () => void {
    listeners.add(listener);
    window.addEventListener('storage', listener);

    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', listener);
    };
}
