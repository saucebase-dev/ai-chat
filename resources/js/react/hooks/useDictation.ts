import { useT } from '@saucebase/react/i18n';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { dictatedText, dictationProblem } from '../../lib/dictation';

type Recognition = {
    continuous: boolean;
    interimResults: boolean;
    lang: string;
    start(): void;
    stop(): void;
    onstart: (() => void) | null;
    onend: (() => void) | null;
    onresult:
        | ((event: {
              results: ArrayLike<ArrayLike<{ transcript: string }>>;
          }) => void)
        | null;
    onerror: ((event: { error: string }) => void) | null;
};

type Browser = {
    SpeechRecognition?: new () => Recognition;
    webkitSpeechRecognition?: new () => Recognition;
};

/**
 * Voice input into a text box, with the browser's speech recognition (the Web Speech API:
 * Chrome, Edge, Safari; not Firefox). Words appear while the user speaks and add to what
 * was already typed.
 */
export function useDictation(text: string, setText: (text: string) => void) {
    const t = useT();
    const [supported, setSupported] = useState(false);
    const [listening, setListening] = useState(false);
    const recognition = useRef<Recognition | null>(null);
    // The handlers read the latest text and setter, not the first render's.
    const latest = useRef({ text, setText, t });
    latest.current = { text, setText, t };

    // In an effect: the server has no window, so the first render says unsupported everywhere.
    useEffect(() => {
        const browser = window as unknown as Browser;
        const Constructor =
            browser.SpeechRecognition ?? browser.webkitSpeechRecognition;

        if (!Constructor) {
            return;
        }

        const instance = new Constructor();
        instance.continuous = true;
        instance.interimResults = true;
        // The page's language, so it hears the words the user types in.
        instance.lang = document.documentElement.lang || 'en-US';

        // ponytail: typing while dictating is overwritten by the next result; track the caret if that matters.
        let before = '';

        instance.onstart = () => {
            setListening(true);
            before = latest.current.text.trimEnd();
        };
        instance.onend = () => setListening(false);
        instance.onresult = (event) =>
            latest.current.setText(dictatedText(before, event.results));
        instance.onerror = (event) => {
            setListening(false);

            const problem = dictationProblem(event.error);

            if (problem) {
                toast.error(latest.current.t('Dictation failed'), {
                    description: latest.current.t(problem),
                });
            }
        };

        recognition.current = instance;
        setSupported(true);

        return () => instance.stop();
    }, []);

    return {
        supported,
        listening,
        toggle: () =>
            listening
                ? recognition.current?.stop()
                : recognition.current?.start(),
        stop: () => recognition.current?.stop(),
    };
}
