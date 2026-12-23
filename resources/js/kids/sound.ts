import { locale } from '@/lib/i18n';
import { useEffect, useState } from 'react';

const KEY = 'kids-sound';
let context: AudioContext | null = null;

export const soundOn = () => localStorage.getItem(KEY) !== 'off';
export const setSound = (on: boolean) => {
    localStorage.setItem(KEY, on ? 'on' : 'off');
    if (!on) window.speechSynthesis?.cancel();
};

const TUNES = { step: [440], win: [523, 659, 784, 1047], wrong: [220, 175], hop: [392, 587], badge: [659, 784, 988, 1319, 1568] };

/** Short tones made by the browser, so there are no sound files. */
export function play(tune: keyof typeof TUNES) {
    if (!soundOn() || typeof AudioContext === 'undefined') return;
    context ??= new AudioContext();
    TUNES[tune].forEach((frequency, i) => {
        const at = context!.currentTime + i * 0.13;
        const [tone, volume] = [context!.createOscillator(), context!.createGain()];
        tone.type = 'triangle';
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(tune === 'step' ? 0.05 : 0.15, at);
        volume.gain.exponentialRampToValueAtTime(0.001, at + 0.18);
        tone.connect(volume).connect(context!.destination);
        tone.start(at);
        tone.stop(at + 0.2);
    });
}

/** Reads text aloud with a voice that is on this device. Null when it has none for this language. */
export function useVoice(): ((text: string) => void) | null {
    const [voice, setVoice] = useState<SpeechSynthesisVoice | null>(null);

    useEffect(() => {
        const speech = window.speechSynthesis;
        if (!speech) return;
        const find = () => setVoice(speech.getVoices().find((one) => one.localService && one.lang.startsWith(locale)) ?? null);
        find();
        speech.addEventListener?.('voiceschanged', find);
        return () => {
            speech.removeEventListener?.('voiceschanged', find);
            speech.cancel();
        };
    }, []);

    return (
        voice &&
        ((text) => {
            const words = new SpeechSynthesisUtterance(text);
            words.voice = voice;
            words.lang = voice.lang;
            words.rate = 0.9;
            window.speechSynthesis.cancel();
            window.speechSynthesis.speak(words);
        })
    );
}
