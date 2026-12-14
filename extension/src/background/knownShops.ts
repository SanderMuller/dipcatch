import { browser } from 'wxt/browser';
import type { ApiClient } from '../api/client';
import { isSignedIn } from '../auth/session';
import { comparableHost, hasPageAccess } from '../settings/store';

const STORAGE_KEY = 'dipcatch.knownShops';
const MAX_AGE_MS = 24 * 60 * 60 * 1000;
const RETRY_AFTER_MS = 60 * 60 * 1000;

interface Stored {
    hosts: string[];
    productPaths: Record<string, string>;
    fetchedAt: number;
}

/**
 * The shops DipCatch reads, from `GET shops`: fetched at most once a day, and
 * again after an update. The list is the same for every user.
 */
export class KnownShops {
    private refreshing: Promise<void> | null = null;

    constructor(private readonly api: ApiClient) {}

    /** The exact host, `www.` dropped: other subdomains are often not the shop. */
    async has(host: string): Promise<boolean> {
        return (await this.stored())?.hosts.includes(comparableHost(host)) ?? false;
    }

    /** Whether the address alone shows a product page, for a shop without structured data. */
    async isProductUrl(url: string): Promise<boolean> {
        const parsed = new URL(url);
        const pattern = (await this.stored())?.productPaths[comparableHost(parsed.hostname)];

        if (pattern === undefined) {
            return false;
        }

        try {
            return new RegExp(pattern).test(parsed.pathname);
        } catch {
            return false;
        }
    }

    /** After an update: the new version may read fields the stored list lacks. */
    async expire(): Promise<void> {
        await this.refreshing;
        const stored = await this.stored();

        if (stored !== null) {
            await browser.storage.local.set({ [STORAGE_KEY]: { ...stored, fetchedAt: 0 } satisfies Stored });
        }
    }

    /** Never awaited by a page: the handle must not wait for DipCatch. */
    refreshIfStale(): Promise<void> {
        this.refreshing ??= this.refresh().finally(() => {
            this.refreshing = null;
        });

        return this.refreshing;
    }

    private async refresh(): Promise<void> {
        const stored = await this.stored();

        if ((stored !== null && Date.now() - stored.fetchedAt < MAX_AGE_MS) || !(await isSignedIn()) || !(await hasPageAccess())) {
            return;
        }

        try {
            const { hosts, product_paths: productPaths } = await this.api.knownShops();
            await browser.storage.local.set({ [STORAGE_KEY]: { hosts: hosts.map(comparableHost), productPaths, fetchedAt: Date.now() } satisfies Stored });
        } catch {
            // Keep the list as it is now, and let it count as fresh for one more
            // hour, so an outage does not get one request per page.
            const current = await this.stored();
            await browser.storage.local.set({ [STORAGE_KEY]: { hosts: current?.hosts ?? [], productPaths: current?.productPaths ?? {}, fetchedAt: Date.now() - MAX_AGE_MS + RETRY_AFTER_MS } satisfies Stored });
        }
    }

    private async stored(): Promise<Stored | null> {
        const value: unknown = (await browser.storage.local.get(STORAGE_KEY))[STORAGE_KEY];

        if (typeof value !== 'object' || value === null) {
            return null;
        }

        const { hosts, productPaths, fetchedAt } = value as Partial<Stored>;

        if (!Array.isArray(hosts) || typeof fetchedAt !== 'number') {
            return null;
        }

        const paths = typeof productPaths === 'object' && productPaths !== null ? productPaths : {};

        return { hosts: hosts.filter((host) => typeof host === 'string'), productPaths: paths, fetchedAt };
    }
}
