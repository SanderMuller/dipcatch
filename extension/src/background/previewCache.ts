import { browser } from 'wxt/browser';
import { ApiError, type SerializedApiError } from '../api/errors';
import type { PagePreview } from '../api/types';
import { comparableHost } from '../settings/store';

const STORAGE_KEY = 'dipcatch.previews';

/** A draft lives 15 minutes on the server, so a stored one keeps at least 5. */
const TTL_MS = 10 * 60 * 1000;

/** Refusals kept like an answer. `page_unreadable` can also be a passing fault: Try again reads afresh. */
const LASTING_ERRORS = new Set(['page_unreadable', 'shop_refuses_reading', 'shop_not_servable', 'not_a_shop', 'invalid_url', 'not_listed', 'choose_variant']);

interface Entry {
    at: number;
    host: string;
    preview?: PagePreview;
    error?: SerializedApiError;
}

/**
 * The answer to a page preview, kept in session storage so reopening the
 * drawer or the popup on the same page does not read it again. Session
 * storage outlives the background worker and ends with the browser.
 */
export class PreviewCache {
    private generation = 0;
    private writes: Promise<unknown> = Promise.resolve();

    /** Taken before a read starts: `remember` drops the answer when a clear or a save came in between. */
    version(): number {
        return this.generation;
    }

    async get(url: string, variantKey: string | null): Promise<PagePreview | ApiError | null> {
        const entry = (await this.entries())[PreviewCache.key(url, variantKey)];

        if (entry === undefined || Date.now() - entry.at > TTL_MS) {
            return null;
        }

        if (entry.error !== undefined) {
            return ApiError.fromJSON(entry.error);
        }

        return entry.preview ?? null;
    }

    async remember(url: string, variantKey: string | null, outcome: PagePreview | ApiError, since: number): Promise<void> {
        if ((outcome instanceof ApiError && !LASTING_ERRORS.has(outcome.code)) || since !== this.generation) {
            return;
        }

        await this.write(async () => {
            const now = Date.now();
            const entries = Object.fromEntries(Object.entries(await this.entries()).filter(([, entry]) => now - entry.at <= TTL_MS));
            entries[PreviewCache.key(url, variantKey)] = outcome instanceof ApiError
                ? { at: now, host: PreviewCache.hostOf(url), error: outcome.toJSON() }
                : { at: now, host: PreviewCache.hostOf(url), preview: outcome };

            await browser.storage.session.set({ [STORAGE_KEY]: entries });
        });
    }

    async forgetHost(host: string | null): Promise<void> {
        if (host === null) {
            return;
        }

        this.generation++;
        const comparable = comparableHost(host);

        await this.write(async () => {
            const entries = Object.fromEntries(Object.entries(await this.entries()).filter(([, entry]) => entry.host !== comparable));
            await browser.storage.session.set({ [STORAGE_KEY]: entries });
        });
    }

    async clear(): Promise<void> {
        this.generation++;
        await this.write(() => browser.storage.session.remove(STORAGE_KEY));
    }

    /** One write at a time: two tabs must not each write back the entries they read. */
    private write(work: () => Promise<void>): Promise<void> {
        const run = this.writes.then(work, work);
        this.writes = run.catch(() => undefined);

        return run;
    }

    private async entries(): Promise<Record<string, Entry>> {
        const value: unknown = (await browser.storage.session.get(STORAGE_KEY))[STORAGE_KEY];

        return typeof value === 'object' && value !== null ? value as Record<string, Entry> : {};
    }

    private static key(url: string, variantKey: string | null): string {
        return `${url}\n${variantKey ?? ''}`;
    }

    private static hostOf(url: string): string {
        try {
            return comparableHost(new URL(url).hostname);
        } catch {
            return '';
        }
    }
}
