import { useEffect, useState } from 'preact/hooks';
import { appearance, siteAppearance, watchAppearance, type Appearance, type SiteAppearance } from '../settings/store';

export function isDark(choice: Appearance, site: SiteAppearance, systemDark: boolean): boolean {
    const effective = choice === 'site' ? site : choice;

    return effective === 'dark' || (effective === 'system' && systemDark);
}

const systemTheme = (): MediaQueryList => window.matchMedia('(prefers-color-scheme: dark)');

export async function resolveDark(): Promise<boolean> {
    const [choice, site] = await Promise.all([appearance(), siteAppearance()]);

    return isDark(choice, site, systemTheme().matches);
}

/**
 * Light or dark, kept current when the setting here, the DipCatch site's
 * setting or the system theme changes. `initial` is read before the first
 * render where it can be, so a dark popup does not flash light.
 */
export function useDark(initial: boolean): boolean {
    const [dark, setDark] = useState(initial);

    useEffect(() => {
        const media = systemTheme();
        const update = (): void => void resolveDark().then(setDark);

        media.addEventListener('change', update);
        const stop = watchAppearance(update);
        // `initial` may predate a change, or be a guess where it was not read in time.
        update();

        return () => {
            media.removeEventListener('change', update);
            stop();
        };
    }, []);

    return dark;
}
