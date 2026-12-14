import { browser } from 'wxt/browser';
import { ApiClient } from '../api/client';
import { ApiError } from '../api/errors';
import type { TrackedOnHost } from '../api/types';
import { isSignedIn, signIn } from '../auth/session';
import { clearTokens } from '../auth/tokens';
import { trackedPageFor } from '../detect/tracked';
import { PAGE_ACCESS, comparableHost, hasPageAccess, hiddenHosts, hideHost } from '../settings/store';
import type { Envelope, MessageMap, MessageType, Reply } from '../shared/messages';
import type { HostCache } from './hostCache';
import type { KnownShops } from './knownShops';
import type { PreviewCache } from './previewCache';

interface BackgroundDeps {
    api: ApiClient;
    hosts: HostCache;
    knownShops: KnownShops;
    previews: PreviewCache;
    onPageAccessChanged: (enabled: boolean) => Promise<void>;
    setBadge: (tabId: number, state: 'none' | 'product' | 'tracked', title: string | null) => Promise<void>;
}

type Handler<T extends MessageType> = (payload: MessageMap[T]['request'], tabId: number | null) => Promise<MessageMap[T]['response']>;

/**
 * Answers every message the popup, the panel and the content script send.
 */
export function createHandlers(deps: BackgroundDeps): { [T in MessageType]: Handler<T> } {
    const { api, hosts, previews } = deps;

    /** A save, or a draft the server refused, changes what a preview on this host would say. */
    const afterSave = async <T>(host: string | null, save: () => Promise<T>): Promise<T> => {
        try {
            return await save();
        } finally {
            hosts.forget(host);
            await previews.forgetHost(host);
        }
    };

    /** False only when the tab is known to show another page now: a shop may change page without a reload. */
    const tabStillShows = async (tabId: number, url: string): Promise<boolean> => {
        const tab = await browser.tabs.get(tabId).catch(() => null);

        return tab?.url === undefined || tab.url === url;
    };

    const trackedOn = async (host: string): Promise<TrackedOnHost> => {
        const cached = hosts.get(host);

        if (cached !== null) {
            return cached;
        }

        const since = hosts.version();
        const onHost = await api.tracked(host);

        // An answer from before a save or a sign-in is stale: ask again.
        return hosts.remember(host, onHost, since) ? onHost : trackedOn(host);
    };

    const account = async () => {
        try {
            return await api.me();
        } catch {
            return null;
        }
    };

    return {
        'auth:status': async () => {
            if (!(await isSignedIn())) {
                return { signedIn: false, account: null };
            }

            const me = await account();

            // A token the server refused is gone after the refresh attempt.
            if (!(await isSignedIn())) {
                hosts.clear();
                await previews.clear();

                return { signedIn: false, account: null };
            }

            return { signedIn: true, account: me };
        },
        'auth:signIn': async () => {
            await signIn();
            hosts.clear();
            await previews.clear();
            void deps.knownShops.expire().then(() => deps.knownShops.refreshIfStale());

            return { account: await account() };
        },
        'auth:signOut': async () => {
            try {
                await api.revokeToken();
            } catch {
                // Offline or already revoked: forget it here regardless.
            }

            await clearTokens();
            hosts.clear();
            await previews.clear();

            return null;
        },
        'api:previewPage': async (payload) => {
            // Signed out, the read must fail as `unauthenticated`, not answer from storage.
            const stored = payload.fresh === true || !(await isSignedIn()) ? null : await previews.get(payload.url, payload.variantKey);

            if (stored instanceof ApiError) {
                throw stored;
            }

            if (stored !== null) {
                return stored;
            }

            const since = previews.version();

            try {
                const preview = await api.previewPage(payload.url, payload.variantKey);
                await previews.remember(payload.url, payload.variantKey, preview, since);

                return preview;
            } catch (error) {
                if (error instanceof ApiError) {
                    await previews.remember(payload.url, payload.variantKey, error, since);
                }

                throw error;
            }
        },
        'api:storeProduct': (payload) => afterSave(payload.host, () => api.storeProduct(payload.draft, payload.title)),
        'api:previewShop': (payload) => api.previewShop(payload.productId, payload.url, payload.variantKey),
        'api:storeShop': (payload) => afterSave(payload.host, () => api.storeShop(payload.productId, payload.draft)),
        'api:keepAsLink': (payload) => afterSave(payload.host, () => api.keepAsLink(payload.productId, payload.url)),
        // Answers at once, from local checks and stored lists only, so the
        // handle does not wait for DipCatch. The tracked state follows in
        // `page:tracked`.
        'page:detected': async (payload, tabId) => {
            // A page script injected before the user turned page access off
            // keeps running until a reload: it gets no badge and no handle.
            if (!(await hasPageAccess())) {
                if (tabId !== null) {
                    await deps.setBadge(tabId, 'none', null);
                }

                return { showHandle: false, found: false };
            }

            void deps.knownShops.refreshIfStale();

            const host = new URL(payload.url).hostname;
            const found = payload.isProduct || await deps.knownShops.isProductUrl(payload.url);

            // Page access may have been turned off during the list lookup.
            if (tabId !== null && await hasPageAccess() && await tabStillShows(tabId, payload.url)) {
                await deps.setBadge(tabId, found ? 'product' : 'none', null);
            }

            // On a shop DipCatch reads itself, every page gets the handle: the
            // server decides on a click, whatever the page's markup says.
            if (!found && !(await deps.knownShops.has(host))) {
                return { showHandle: false, found };
            }

            return { showHandle: !(await hiddenHosts()).includes(comparableHost(host)), found };
        },
        'page:tracked': async (payload, tabId) => {
            if (!(await hasPageAccess()) || !(await isSignedIn())) {
                return { tracked: false };
            }

            const url = new URL(payload.url);
            let onHost: TrackedOnHost;

            try {
                onHost = await trackedOn(url.hostname);
            } catch {
                return { tracked: false };
            }

            const tracked = trackedPageFor(url, onHost.pages);

            // Page access may have been turned off during the lookup.
            if (tracked === null || !(await hasPageAccess())) {
                return { tracked: false };
            }

            if (tabId !== null && await tabStillShows(tabId, payload.url)) {
                await deps.setBadge(tabId, 'tracked', tracked.product_title);
            }

            return { tracked: true };
        },
        'settings:pageAccessChanged': async (payload) => {
            await deps.onPageAccessChanged(payload.enabled);

            if (payload.enabled) {
                void deps.knownShops.refreshIfStale();
            }

            return null;
        },
        'settings:hideHost': async (payload) => {
            await hideHost(payload.host);

            return null;
        },
        'settings:pageAccessOff': async () => {
            await browser.permissions.remove(PAGE_ACCESS);
            await deps.onPageAccessChanged(false);

            return null;
        },
    };
}

export async function dispatch(handlers: ReturnType<typeof createHandlers>, message: Envelope, tabId: number | null): Promise<Reply<unknown>> {
    const handler = handlers[message.type] as Handler<MessageType> | undefined;

    if (handler === undefined) {
        return { ok: false, error: new ApiError('server_error', `Unknown message ${message.type}.`, 0).toJSON() };
    }

    try {
        return { ok: true, data: await handler(message.payload as never, tabId) };
    } catch (error) {
        const apiError = error instanceof ApiError
            ? error
            : new ApiError('server_error', error instanceof Error ? error.message : 'Unknown error.', 0);

        return { ok: false, error: apiError.toJSON() };
    }
}
