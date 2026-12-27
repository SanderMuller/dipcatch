import { assertReleaseBuild } from '../app.config';
import { en } from '../src/i18n/en';
import { nl } from '../src/i18n/nl';
import { formatMoment, language, t } from '../src/i18n';

const live = {
    EXPO_PUBLIC_DIPCATCH_URL: 'https://dipcatch.eu',
    EXPO_PUBLIC_DIPCATCH_CLIENT_ID: 'client-1',
    EXPO_PUBLIC_SENTRY_DSN: 'https://key@sentry.example/1',
    GOOGLE_SERVICES_FILE: '/keys/google-services.json',
};

describe('release build', () => {
    it('accepts the live values', () => {
        expect(() => assertReleaseBuild(live)).not.toThrow();
    });

    it.each(Object.keys(live))('stops without %s', (name) => {
        expect(() => assertReleaseBuild({ ...live, [name]: '' })).toThrow(name);
    });

    it('stops with the address of another DipCatch', () => {
        expect(() => assertReleaseBuild({ ...live, EXPO_PUBLIC_DIPCATCH_URL: 'https://dipcatch.test' })).toThrow('https://dipcatch.eu');
    });
});

describe('texts', () => {
    afterEach(() => language.set('en'));

    it('has the same placeholders in both languages', () => {
        const placeholders = (text: string): string[] => (text.match(/:[a-z]+/gi) ?? []).sort();

        for (const key of Object.keys(en) as (keyof typeof en)[]) {
            expect([key, placeholders(nl[key])]).toEqual([key, placeholders(en[key])]);
        }
    });

    it('fills in values in the language of the app', () => {
        language.set('nl');

        expect(t('account.productsOf', { used: 3, max: 10 })).toBe('3 van 10');
    });

    it('names the day only for a moment before today', () => {
        const now = new Date(2026, 11, 26, 15, 0);

        expect(formatMoment(new Date(2026, 11, 26, 9, 5), now)).toBe('09:05');
        expect(formatMoment(new Date(2026, 11, 25, 9, 5), now)).toMatch(/25.*09:05|Dec.*09:05/);
    });
});
