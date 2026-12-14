import { browser } from 'wxt/browser';

/**
 * The user's settings, in `storage.local`.
 */
const HIDDEN_HOSTS = 'dipcatch.hiddenHosts';

const PAGE_ACCESS_OFFERED = 'dipcatch.pageAccessOffered';

export const PAGE_ACCESS = { origins: ['https://*/*'] };

export async function hasPageAccess(): Promise<boolean> {
    return browser.permissions.contains(PAGE_ACCESS);
}

export async function hiddenHosts(): Promise<string[]> {
    const stored = await browser.storage.local.get(HIDDEN_HOSTS);
    const hosts = stored[HIDDEN_HOSTS];

    return Array.isArray(hosts) ? hosts.filter((host): host is string => typeof host === 'string') : [];
}

export async function hideHost(host: string): Promise<void> {
    const hosts = new Set(await hiddenHosts());
    hosts.add(comparableHost(host));
    await browser.storage.local.set({ [HIDDEN_HOSTS]: [...hosts].sort() });
}

export async function showHost(host: string): Promise<void> {
    const hosts = (await hiddenHosts()).filter((entry) => entry !== comparableHost(host));
    await browser.storage.local.set({ [HIDDEN_HOSTS]: hosts });
}

const APPEARANCE = 'dipcatch.appearance';
const SITE_APPEARANCE = 'dipcatch.siteAppearance';

export type SiteAppearance = 'light' | 'dark' | 'system';

/** The extension's own choice: `site` follows the DipCatch site. */
export type Appearance = 'site' | SiteAppearance;

const SITE_APPEARANCES: readonly string[] = ['light', 'dark', 'system'];

export async function appearance(): Promise<Appearance> {
    const stored = (await browser.storage.local.get(APPEARANCE))[APPEARANCE];

    return typeof stored === 'string' && SITE_APPEARANCES.includes(stored) ? (stored as SiteAppearance) : 'site';
}

export async function setAppearance(choice: Appearance): Promise<void> {
    await browser.storage.local.set({ [APPEARANCE]: choice });
}

/** The site's own default is light, as on the site before a choice is stored. */
export async function siteAppearance(): Promise<SiteAppearance> {
    const stored = (await browser.storage.local.get(SITE_APPEARANCE))[SITE_APPEARANCE];

    return typeof stored === 'string' && SITE_APPEARANCES.includes(stored) ? (stored as SiteAppearance) : 'light';
}

export async function rememberSiteAppearance(value: string | null): Promise<void> {
    await browser.storage.local.set({ [SITE_APPEARANCE]: value !== null && SITE_APPEARANCES.includes(value) ? value : 'light' });
}

export function watchAppearance(onChange: () => void): () => void {
    const listener = (changes: Record<string, unknown>, area: string): void => {
        if (area === 'local' && (APPEARANCE in changes || SITE_APPEARANCE in changes)) {
            onChange();
        }
    };

    browser.storage.onChanged.addListener(listener);

    return () => browser.storage.onChanged.removeListener(listener);
}

const HANDLE_SHARE = 'dipcatch.handleShare';

export async function pageAccessOffered(): Promise<boolean> {
    return (await browser.storage.local.get(PAGE_ACCESS_OFFERED))[PAGE_ACCESS_OFFERED] === true;
}

export async function rememberPageAccessOffered(): Promise<void> {
    await browser.storage.local.set({ [PAGE_ACCESS_OFFERED]: true });
}

/** Where the user dragged the drawer handle, as a share of the window height. */
export async function handleShare(): Promise<number | null> {
    const stored = (await browser.storage.local.get(HANDLE_SHARE))[HANDLE_SHARE];

    return typeof stored === 'number' && stored >= 0 && stored <= 1 ? stored : null;
}

export async function setHandleShare(share: number): Promise<void> {
    await browser.storage.local.set({ [HANDLE_SHARE]: Math.min(1, Math.max(0, share)) });
}

/** Calls `onChange` when `host` is hidden or shown again, from any view. */
export function watchHiddenHost(host: string, onChange: () => void): () => void {
    const target = comparableHost(host);
    const includes = (list: unknown): boolean => Array.isArray(list) && list.includes(target);
    const listener = (changes: Record<string, { oldValue?: unknown; newValue?: unknown }>, area: string): void => {
        const change = changes[HIDDEN_HOSTS];

        if (area === 'local' && change !== undefined && includes(change.oldValue) !== includes(change.newValue)) {
            onChange();
        }
    };

    browser.storage.onChanged.addListener(listener);

    return () => browser.storage.onChanged.removeListener(listener);
}

/** `www.` dropped, as DipCatch compares hosts. */
export function comparableHost(host: string): string {
    return host.toLowerCase().replace(/^www\./, '');
}
