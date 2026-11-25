/**
 * What each tool reads as in a reply's steps. Adding a tool is one entry here;
 * a tool without one still shows, under its own name.
 */
export const TOOL_LABELS: Record<string, { running: string; done: string; failed: string }> = {
    about_my_account: {
        running: 'Looking up your account',
        done: 'Looked up your account',
        failed: 'Could not read your account',
    },
    generate_image: {
        running: 'Creating an image',
        done: 'Created an image',
        failed: 'Could not create the image',
    },
};

export function toolLabel(name: string, state: 'running' | 'done' | 'failed'): string {
    return TOOL_LABELS[name]?.[state] ?? name.replaceAll('_', ' ');
}

export interface GeneratedImage {
    url: string;
    prompt: string;
}

/** The images a reply generated, read from its generate_image results. */
export function imagesIn(parts: { type: string; state?: string; output?: unknown }[]): GeneratedImage[] {
    return parts.flatMap((part) => {
        if (part.type !== 'tool-generate_image' || part.state !== 'output-available') {
            return [];
        }

        try {
            const image = JSON.parse(String(part.output)) as Partial<GeneratedImage>;

            return image.url ? [{ url: image.url, prompt: image.prompt ?? '' }] : [];
        } catch {
            // A prose answer ("No image was described…") is not an image.
            return [];
        }
    });
}
