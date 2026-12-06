import { browser } from 'wxt/browser';

/**
 * The user's settings, in `storage.local`.
 */
const HIDDEN_HOSTS = 'dipcatch.hiddenHosts';

/** The host permission behind the badge and the inline button. */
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

/** `www.` dropped, as DipCatch compares hosts. */
export function comparableHost(host: string): string {
    return host.toLowerCase().replace(/^www\./, '');
}
