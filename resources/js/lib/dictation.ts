/**
 * The message box's text while dictating: what was typed before, then everything heard
 * this session. Continuous recognition rewrites the whole utterance on every event, so
 * it is rebuilt from all the results each time, interim ones included: they are what
 * makes words appear while the user speaks.
 */
export function dictatedText(before: string, results: ArrayLike<ArrayLike<{ transcript: string }>>): string {
    let heard = '';

    for (let i = 0; i < results.length; i++) {
        heard += results[i][0]?.transcript ?? '';
    }

    heard = heard.trim();

    return before && heard ? `${before} ${heard}` : before || heard;
}

const SILENT = 'No sound reached the browser. Check which microphone it uses, then try again.';

/**
 * What to tell the user when recognition fails, as a translation key, or null when
 * nothing went wrong: stopping on purpose reports as 'aborted'. Silence ('no-speech')
 * is reported too, since a wrong or muted input device looks exactly like that.
 */
export function dictationProblem(error: string): string | null {
    const messages: Record<string, string | null> = {
        aborted: null,
        'no-speech': SILENT,
        'audio-capture': SILENT,
        'not-allowed': 'Allow the microphone for this site, then try again.',
    };

    return error in messages ? messages[error] : error;
}
