import { describe, expect, it } from 'vitest';
import { dictatedText, dictationProblem } from './dictation';

/** Speech results the way the browser hands them over: a list of results, each with its best alternative first. */
const results = (...segments: string[]) => segments.map((transcript) => [{ transcript }]);

describe('dictatedText', () => {
    it('keeps every segment of the session, not only the latest', () => {
        expect(dictatedText('', results('Plan a weekend', ' in Lisbon'))).toBe('Plan a weekend in Lisbon');
    });

    it('adds to what was typed before, with one space between', () => {
        expect(dictatedText('Hi.', results('Draw a cat'))).toBe('Hi. Draw a cat');
    });

    it('leaves the typed text alone until something is heard', () => {
        expect(dictatedText('Hi.', results())).toBe('Hi.');
    });
});

describe('dictationProblem', () => {
    it('stays quiet when the user stopped on purpose', () => {
        expect(dictationProblem('aborted')).toBeNull();
    });

    it('tells the user what to check when the browser heard nothing or was refused', () => {
        expect(dictationProblem('no-speech')).toBe('No sound reached the browser. Check which microphone it uses, then try again.');
        expect(dictationProblem('audio-capture')).toBe('No sound reached the browser. Check which microphone it uses, then try again.');
        expect(dictationProblem('not-allowed')).toBe('Allow the microphone for this site, then try again.');
    });

    it('passes any other error through', () => {
        expect(dictationProblem('network')).toBe('network');
    });
});
