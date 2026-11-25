/**
 * What each tool reads as in a reply's steps. Adding a tool is one entry here;
 * a tool without one still shows, under its own name.
 */
export const TOOL_LABELS: Record<string, { running: string; done: string; failed: string }> = {};

export function toolLabel(name: string, state: 'running' | 'done' | 'failed'): string {
    return TOOL_LABELS[name]?.[state] ?? name.replaceAll('_', ' ');
}
