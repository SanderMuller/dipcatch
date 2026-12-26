import { getCalendars, getLocales } from 'expo-localization';
import { createStore } from '../store';
import { en } from './en';
import { nl } from './nl';

export type Texts = Record<keyof typeof en, string>;
export type TextKey = keyof Texts;
export type Language = 'en' | 'nl';

/** Dutch for a phone in Dutch, English for every other language. */
export function phoneLanguage(): Language {
    return getLocales()[0].languageCode === 'nl' ? 'nl' : 'en';
}

/** Android keeps the app alive when the phone's language changes, so the root screen updates this. */
export const language = createStore<Language>(phoneLanguage());

export function t(key: TextKey, values: Record<string, string | number> = {}): string {
    const texts: Texts = language.get() === 'nl' ? nl : en;

    return texts[key].replace(/:([a-z]+)/gi, (placeholder, name: string) => String(values[name] ?? placeholder));
}

/** A time of today, or a date and a time before that, in the app's language and the phone's clock. */
export function formatMoment(moment: Date, now: Date = new Date()): string {
    const isToday = moment.toDateString() === now.toDateString();

    return new Intl.DateTimeFormat(language.get(), {
        ...(isToday ? {} : { day: 'numeric', month: 'short' }),
        hour: '2-digit',
        minute: '2-digit',
        hour12: getCalendars()[0].uses24hourClock === false,
    }).format(moment);
}

/** A day, with the year when it is not this one. */
export function formatDay(day: Date, now: Date = new Date()): string {
    return new Intl.DateTimeFormat(language.get(), {
        day: 'numeric',
        month: 'short',
        ...(day.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }),
    }).format(day);
}
