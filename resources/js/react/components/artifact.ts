import { createContext, useContext } from 'react';

/** A piece of a reply opened on its own, beside the chat: a long code block or an image. */
export type Artifact =
    | { kind: 'code'; title: string; language: string; code: string }
    | { kind: 'image'; title: string; url: string };

/** Provided by the chat page; replies call it to open an artifact in the side panel. */
export const OpenArtifactContext = createContext<
    ((artifact: Artifact) => void) | null
>(null);

export const useOpenArtifact = () => useContext(OpenArtifactContext);

/** Code at least this long is worth a panel of its own. */
export const ARTIFACT_MIN_LINES = 15;
