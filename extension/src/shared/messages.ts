import { browser } from 'wxt/browser';
import { ApiError, type SerializedApiError } from '../api/errors';
import type { Account, PagePreview, ProductSummary, ShopPreview } from '../api/types';

/**
 * Everything the popup, the in-page panel and the content script ask the
 * background script. Only the background script holds the token and talks
 * to the API.
 */
export interface MessageMap {
    'auth:status': { request: Record<string, never>; response: { signedIn: boolean; account: Account | null } };
    'auth:signIn': { request: Record<string, never>; response: { account: Account | null } };
    'auth:signOut': { request: Record<string, never>; response: null };
    /** `fresh` skips the stored answer: Try again, or a draft that went stale. */
    'api:previewPage': { request: { url: string; variantKey: string | null; fresh?: boolean }; response: PagePreview };
    'api:storeProduct': { request: { draft: string; title: string | null; host: string | null }; response: ProductSummary };
    'api:previewShop': { request: { productId: string; url: string; variantKey: string | null }; response: ShopPreview };
    'api:storeShop': { request: { productId: string; draft: string; host: string | null }; response: ProductSummary };
    'api:keepAsLink': { request: { productId: string; url: string; host: string | null }; response: ProductSummary };
    'page:detected': { request: { url: string; isProduct: boolean }; response: { showHandle: boolean; found: boolean } };
    'page:tracked': { request: { url: string }; response: { tracked: boolean } };
    'settings:pageAccessChanged': { request: { enabled: boolean }; response: null };
    'settings:hideHost': { request: { host: string }; response: null };
    'settings:pageAccessOff': { request: Record<string, never>; response: null };
}

export type MessageType = keyof MessageMap;

/**
 * What the page script and its panel may ask. Signing out and turning page
 * access on stay with the popup; the handle may only turn page access off.
 */
export const PAGE_MESSAGES: ReadonlySet<string> = new Set<MessageType>([
    'auth:status',
    'auth:signIn',
    'api:previewPage',
    'api:storeProduct',
    'api:previewShop',
    'api:storeShop',
    'api:keepAsLink',
    'page:detected',
    'page:tracked',
    'settings:hideHost',
    'settings:pageAccessOff',
]);

export interface Envelope<T extends MessageType = MessageType> {
    type: T;
    payload: MessageMap[T]['request'];
}

export type Reply<T> = { ok: true; data: T } | { ok: false; error: SerializedApiError };

/**
 * Ask the background script. Throws an `ApiError` on a refusal.
 */
export async function send<T extends MessageType>(type: T, payload: MessageMap[T]['request']): Promise<MessageMap[T]['response']> {
    const reply = (await browser.runtime.sendMessage({ type, payload } satisfies Envelope<T>)) as Reply<MessageMap[T]['response']> | undefined;

    if (reply === undefined) {
        throw new ApiError('server_error', 'The extension did not answer.', 0);
    }

    if (!reply.ok) {
        throw ApiError.fromJSON(reply.error);
    }

    return reply.data;
}

export function isEnvelope(value: unknown): value is Envelope {
    return typeof value === 'object' && value !== null && typeof (value as { type?: unknown }).type === 'string';
}
