import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, ref, type Ref } from 'vue';
import { toast } from 'vue-sonner';
import { dictatedText, dictationProblem } from '../../lib/dictation';

type Recognition = {
    continuous: boolean;
    interimResults: boolean;
    lang: string;
    start(): void;
    stop(): void;
    onstart: (() => void) | null;
    onend: (() => void) | null;
    onresult: ((event: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void) | null;
    onerror: ((event: { error: string }) => void) | null;
};

/**
 * Voice input into a text box, with the browser's speech recognition (the Web Speech
 * API: Chrome, Edge, Safari; not Firefox). Words appear while the user speaks and add
 * to what was already typed.
 */
export function useDictation(text: Ref<string>) {
    const browser = window as unknown as { SpeechRecognition?: new () => Recognition; webkitSpeechRecognition?: new () => Recognition };
    const Recognition = browser.SpeechRecognition ?? browser.webkitSpeechRecognition;
    const supported = Recognition !== undefined;
    const listening = ref(false);
    const recognition = Recognition ? new Recognition() : null;

    if (recognition) {
        recognition.continuous = true;
        recognition.interimResults = true;
        // The page's language, so it hears the words the user types in.
        recognition.lang = document.documentElement.lang || 'en-US';

        // ponytail: typing while dictating is overwritten by the next result; track the caret if that matters.
        let before = '';

        recognition.onstart = () => {
            listening.value = true;
            before = text.value.trimEnd();
        };
        recognition.onend = () => (listening.value = false);
        recognition.onresult = (event) => (text.value = dictatedText(before, event.results));
        recognition.onerror = (event) => {
            listening.value = false;

            const problem = dictationProblem(event.error);

            if (problem) {
                toast.error(trans('Dictation failed'), { description: trans(problem) });
            }
        };
    }

    onBeforeUnmount(() => recognition?.stop());

    return {
        supported,
        listening,
        toggle: () => (listening.value ? recognition?.stop() : recognition?.start()),
        stop: () => recognition?.stop(),
    };
}
