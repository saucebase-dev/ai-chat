import { useCallback, useMemo, useSyncExternalStore } from 'react';
import { readStored, subscribeStored, writeStored } from '../../lib/stored';

/**
 * A value kept in localStorage, as JSON. The server snapshot is null, so a server-rendered
 * page hydrates with the fallback and React then re-renders with what was saved.
 */
// ponytail: same idea as core's useSidebarState store (not exported there); export it from core if a third copy appears.
export function useStored<T>(key: string, fallback: T) {
    const raw = useSyncExternalStore(
        subscribeStored,
        () => readStored(key),
        () => null,
    );

    const value = useMemo<T>(() => {
        try {
            return raw !== null ? (JSON.parse(raw) as T) : fallback;
        } catch {
            return fallback;
        }
    }, [raw, fallback]);

    const setValue = useCallback(
        (next: T) => writeStored(key, JSON.stringify(next)),
        [key],
    );

    return [value, setValue] as const;
}
