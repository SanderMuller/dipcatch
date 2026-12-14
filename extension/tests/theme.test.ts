import { fakeBrowser } from 'wxt/testing/fake-browser';
import { appearance, rememberSiteAppearance, siteAppearance } from '../src/settings/store';
import { isDark } from '../src/ui/theme';

describe('appearance', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('follows the DipCatch site until the user picks a theme here', () => {
        expect(isDark('site', 'dark', false)).toBe(true);
        expect(isDark('site', 'light', true)).toBe(false);
        expect(isDark('light', 'dark', true)).toBe(false);
        expect(isDark('dark', 'light', false)).toBe(true);
    });

    it('reads "system" from the system theme, whoever chose it', () => {
        expect(isDark('system', 'light', true)).toBe(true);
        expect(isDark('site', 'system', true)).toBe(true);
        expect(isDark('site', 'system', false)).toBe(false);
    });

    it('defaults to the site, and the site to light, as the site does', async () => {
        expect(await appearance()).toBe('site');
        expect(await siteAppearance()).toBe('light');
    });

    it('stores the site setting, and treats an empty or unknown one as light', async () => {
        await rememberSiteAppearance('dark');
        expect(await siteAppearance()).toBe('dark');

        await rememberSiteAppearance(null);
        expect(await siteAppearance()).toBe('light');

        await rememberSiteAppearance('sepia');
        expect(await siteAppearance()).toBe('light');
    });
});
