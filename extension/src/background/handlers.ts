import { ApiClient } from '../api/client';
import { ApiError } from '../api/errors';
import { isSignedIn, signIn } from '../auth/session';
import { clearTokens } from '../auth/tokens';
import { trackedPageFor } from '../detect/tracked';
import { comparableHost, hasPageAccess, hiddenHosts, hideHost } from '../settings/store';
import type { Envelope, MessageMap, MessageType, Reply } from '../shared/messages';
import type { HostCache } from './hostCache';

interface BackgroundDeps {
    api: ApiClient;
    hosts: HostCache;
    onPageAccessChanged: (enabled: boolean) => Promise<void>;
    setBadge: (tabId: number, state: 'none' | 'product' | 'tracked', title: string | null) => Promise<void>;
}

type Handler<T extends MessageType> = (payload: MessageMap[T]['request'], tabId: number | null) => Promise<MessageMap[T]['response']>;

/**
 * Answers every message the popup, the panel and the content script send.
 */
export function createHandlers(deps: BackgroundDeps): { [T in MessageType]: Handler<T> } {
    const { api, hosts } = deps;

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
            return { signedIn: await isSignedIn(), account: me };
        },
        'auth:signIn': async () => {
            await signIn();
            hosts.clear();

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

            return null;
        },
        'api:previewPage': (payload) => api.previewPage(payload.url, payload.variantKey),
        'api:storeProduct': async (payload) => {
            const product = await api.storeProduct(payload.draft, payload.title);
            hosts.forget(payload.host);

            return product;
        },
        'api:previewShop': (payload) => api.previewShop(payload.productId, payload.url, payload.variantKey),
        'api:storeShop': async (payload) => {
            const product = await api.storeShop(payload.productId, payload.draft);
            hosts.forget(payload.host);

            return product;
        },
        'api:keepAsLink': async (payload) => {
            const product = await api.keepAsLink(payload.productId, payload.url);
            hosts.forget(payload.host);

            return product;
        },
        'page:detected': async (payload, tabId) => {
            const url = new URL(payload.url);
            const hidden = (await hiddenHosts()).includes(comparableHost(url.hostname));

            // A page script injected before the user turned page access off
            // keeps running until a reload: it gets no lookup and no button.
            if (!payload.isProduct || !(await hasPageAccess())) {
                if (tabId !== null) {
                    await deps.setBadge(tabId, 'none', null);
                }

                return { showButton: false };
            }

            let tracked = null;

            if (await isSignedIn()) {
                let onHost = hosts.get(url.hostname);

                if (onHost === null) {
                    try {
                        onHost = await api.tracked(url.hostname);
                        hosts.set(url.hostname, onHost);
                    } catch {
                        onHost = null;
                    }
                }

                tracked = onHost === null ? null : trackedPageFor(url, onHost.pages);
            }

            // Page access may have been turned off during the lookup.
            if (!(await hasPageAccess())) {
                return { showButton: false };
            }

            if (tabId !== null) {
                await deps.setBadge(tabId, tracked === null ? 'product' : 'tracked', tracked?.product_title ?? null);
            }

            return { showButton: !hidden };
        },
        'settings:pageAccessChanged': async (payload) => {
            await deps.onPageAccessChanged(payload.enabled);

            return null;
        },
        'settings:hideHost': async (payload) => {
            await hideHost(payload.host);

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
