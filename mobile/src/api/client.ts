import { accessToken, endSession, sessionNumber } from '../auth/session';
import { config } from '../config';
import type { ListChange } from '../db/outbox';
import { language } from '../i18n';
import { ApiError } from './errors';
import { send, type Answer } from './http';
import type {
    Account,
    AlertInput,
    Alerts,
    Billing,
    FoundProduct,
    History,
    PagePreview,
    ProductDetail,
    ProductSummary,
    PurchaseAnswer,
    SearchAnswer,
    ShoppingList,
    ShopPreview,
} from './types';
import { updateRequired } from './update';

const TIMEOUT_MS = 20_000;

/** DipCatch reads the shop's page while the app waits. */
const PAGE_TIMEOUT_MS = 60_000;

interface Options {
    body?: unknown;
    signal?: AbortSignal;
    timeoutMs?: number;
}

let onAnswer = (): void => {};

/** Runs after every request that went well: there is a connection. Returns how to stop it. */
export function whenServerAnswers(run: () => void): () => void {
    onAnswer = run;

    return () => {
        onAnswer = () => {};
    };
}

/** Every call to `/api/mobile/v1` goes through here. */
async function request<T>(method: string, path: string, options: Options = {}): Promise<T> {
    const session = sessionNumber();
    let token = await accessToken();
    let answer = token === null ? null : await sendAs(token, method, path, options);

    // Never repeat a request of an ended session with the token of the next one.
    if (answer?.status === 401 && session === sessionNumber()) {
        token = await accessToken(token);
        answer = token === null ? null : await sendAs(token, method, path, options);
    }

    if (answer === null || answer.status === 401) {
        endSession({ byServer: true, session });

        throw new ApiError('unauthenticated', 'Signed out.', 401);
    }

    if (!answer.ok) {
        const error = ApiError.from(answer);

        if (error.code === 'app_outdated') {
            updateRequired.set(true);
        }

        throw error;
    }

    if (answer.status !== 204 && answer.body === undefined) {
        // Not DipCatch's answer, but for example the sign-in page of a public network.
        throw ApiError.offline();
    }

    onAnswer();

    return answer.body as T;
}

function sendAs(token: string, method: string, path: string, options: Options): Promise<Answer> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Accept-Language': language.get(),
        Authorization: `Bearer ${token}`,
        'X-DipCatch-App': `android/${config.version}/${config.versionCode}`,
    };

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    return send(
        `${config.apiUrl}/api/mobile/v1/${path}`,
        { method, headers, body: options.body === undefined ? undefined : JSON.stringify(options.body) },
        options.timeoutMs ?? TIMEOUT_MS,
        options.signal,
    );
}

/** Encodes every value, so a slash or a question mark in an id stays part of the id. */
function path(parts: TemplateStringsArray, ...values: string[]): string {
    return String.raw({ raw: parts }, ...values.map((value) => encodeURIComponent(value)));
}

async function product(method: string, address: string, body?: unknown): Promise<ProductDetail> {
    return (await request<{ product: ProductDetail }>(method, address, { body })).product;
}

async function added(address: string, body: unknown): Promise<FoundProduct> {
    return (await request<{ product: FoundProduct }>('POST', address, { body, timeoutMs: PAGE_TIMEOUT_MS })).product;
}

export const api = {
    account: (signal?: AbortSignal): Promise<Account> => request('GET', 'me', { signal }),
    updateAccount: (change: { store_alerts: boolean }): Promise<Account> => request('PATCH', 'me', { body: change }),
    // DipCatch first ends the subscriptions at Stripe and Google Play.
    deleteAccount: (email: string): Promise<void> => request('DELETE', 'account', { body: { email }, timeoutMs: PAGE_TIMEOUT_MS }),
    startTrial: async (): Promise<Billing> => (await request<{ billing: Billing }>('POST', 'billing/trial')).billing,
    /** `recovery`: nobody just bought this, so `message` is only there for news. */
    confirmPurchase: (token: string, recovery: boolean): Promise<PurchaseAnswer> =>
        request('POST', 'billing/play/purchases', { body: { purchase_token: token, recovery }, timeoutMs: PAGE_TIMEOUT_MS }),
    revokeToken: (): Promise<void> => request('DELETE', 'token', { timeoutMs: 5_000 }),

    alerts: (signal?: AbortSignal): Promise<Alerts> => request('GET', 'notifications', { signal }),
    /** All of them without `ids`. */
    readAlerts: (ids?: string[]): Promise<{ unread_count: number }> => request('POST', 'notifications/read', { body: { ids } }),
    registerPhone: (installation: string, pushToken: string): Promise<void> =>
        request('PUT', path`devices/${installation}`, {
            body: { push_token: pushToken, platform: 'android', app_version: config.version },
            timeoutMs: 10_000,
        }),
    removePhone: (installation: string): Promise<void> => request('DELETE', path`devices/${installation}`, { timeoutMs: 5_000 }),

    products: async (signal?: AbortSignal): Promise<ProductSummary[]> =>
        (await request<{ products: ProductSummary[] }>('GET', 'products', { signal })).products,
    product: async (id: string, signal?: AbortSignal): Promise<ProductDetail> =>
        (await request<{ product: ProductDetail }>('GET', path`products/${id}`, { signal })).product,
    history: async (id: string, range: string, signal?: AbortSignal): Promise<History> =>
        (await request<{ history: History }>('GET', path`products/${id}/history?range=${range}`, { signal })).history,
    updateProduct: (id: string, change: { title?: string; paused?: boolean }): Promise<ProductDetail> => product('PATCH', path`products/${id}`, change),
    deleteProduct: (id: string): Promise<void> => request('DELETE', path`products/${id}`),
    removeShop: (id: string, shopId: string): Promise<ProductDetail> => product('DELETE', path`products/${id}/shops/${shopId}`),
    setAlert: (id: string, alert: AlertInput): Promise<ProductDetail> => product('PUT', path`products/${id}/alert`, alert),
    removeAlert: (id: string): Promise<ProductDetail> => product('DELETE', path`products/${id}/alert`),

    shoppingList: (signal?: AbortSignal): Promise<ShoppingList> => request('GET', 'shopping-list', { signal }),
    changeShoppingList: async (waiting: ListChange[]): Promise<ShoppingList> => {
        const changes = waiting.map(({ id, product_id, listed_at, action }) => ({ id, product_id, listed_at, action }));
        const { skipped: _skipped, ...list } = await request<ShoppingList & { skipped: string[] }>('POST', 'shopping-list/changes', {
            body: { changes },
        });

        return list;
    },

    search: (text: string, signal?: AbortSignal): Promise<SearchAnswer> =>
        request('GET', path`search?q=${text}`, { signal, timeoutMs: PAGE_TIMEOUT_MS }),
    previewPage: (url: string, variantKey: string | null, signal?: AbortSignal): Promise<PagePreview> =>
        request('POST', 'pages/preview', { body: { url, variant_key: variantKey }, signal, timeoutMs: PAGE_TIMEOUT_MS }),
    storeProduct: (draft: string, title: string | null): Promise<FoundProduct> => added('products', { draft, title }),
    previewShop: (id: string, url: string, variantKey: string | null, signal?: AbortSignal): Promise<ShopPreview> =>
        request('POST', path`products/${id}/shops/preview`, {
            body: { url, variant_key: variantKey },
            signal,
            timeoutMs: PAGE_TIMEOUT_MS,
        }),
    storeShop: (id: string, draft: string): Promise<FoundProduct> => added(path`products/${id}/shops`, { draft }),
    keepAsLink: (id: string, url: string): Promise<FoundProduct> => added(path`products/${id}/shops`, { keep_as_link: true, url }),
};
