import { queryClient } from '../src/api/queryClient';
import type { AlertMessage, History, HistoryRow, ListItem, ProductDetail, ProductShop, ProductSummary } from '../src/api/types';
import { updateRequired } from '../src/api/update';
import { endSession, startSession } from '../src/auth/session';
import type { Tokens } from '../src/auth/storage';
import { language } from '../src/i18n';
import { takeWaitingScreen } from '../src/links/waitingScreen';

export const fetcher = jest.fn<Promise<Response>, [string, RequestInit]>();

/** The phone's notification settings, and what Android tells the app. */
export const android = jest.requireMock<{
    state: {
        granted: boolean;
        canAskAgain: boolean;
        willAllow: boolean;
        token: string;
        channel: { id: string; name: string; importance: number } | null;
        tapped: unknown;
        received: Set<() => void>;
        taps: Set<() => void>;
    };
    tell: (listeners: Set<() => void>) => void;
    tellToken: () => void;
}>('expo-notifications');

type StoreListeners = Set<(event: unknown) => void>;

export const play = jest.requireMock<{
    state: { missing: boolean; offers: unknown[]; owned: unknown[]; purchased: StoreListeners; failed: StoreListeners };
}>('expo-iap').state;

/** A plan as `expo-iap` gives it, or with `offer` an extra offer on that plan. */
export function playOffer(basePlan: string, price: string, offer: string | null = null) {
    const phases = [...(offer === null ? [] : ['€0.99']), price].map((formattedPrice) => ({ formattedPrice }));

    return {
        id: offer ?? basePlan,
        basePlanIdAndroid: basePlan,
        offerTokenAndroid: `offer-${offer ?? basePlan}`,
        displayPrice: phases[0]?.formattedPrice,
        pricingPhasesAndroid: { pricingPhaseList: phases },
    };
}

export function playPurchase(purchaseToken: string) {
    return { productId: 'pro', purchaseToken, purchaseState: 'purchased' };
}

/** Somebody taps an alert. `path` is the page of the website it is about. */
export function tapAlert(path?: string): void {
    const data = path === undefined ? {} : { path };
    android.state.tapped = { notification: { request: { identifier: 'alert-1', content: { data } } } };
    android.tell(android.state.taps);
}

/** A phone with the app just installed, and a server that answers what a test tells it to. */
export function emptyPhone(): void {
    endSession({ byServer: false });
    jest.requireMock<{ values: Map<string, string> }>('expo-secure-store').values.clear();
    queryClient.clear();
    takeWaitingScreen();
    language.set('en');
    updateRequired.set(false);
    Object.assign(android.state, { granted: false, canAskAgain: true, willAllow: true, token: 'push-1', channel: null, tapped: null });
    Object.assign(play, { missing: false, offers: [], owned: [] });
    fetcher.mockReset();
    globalThis.fetch = fetcher as unknown as typeof fetch;
}

export function answer(status: number, body?: unknown, headers: Record<string, string> = {}): Response {
    return new Response(body === undefined ? null : JSON.stringify(body), { status, headers });
}

export function refusal(status: number, code: string, message = 'The server says no.'): Response {
    return answer(status, { error: { code, message, actions: [], details: {} } });
}

export function tokenAnswer(name: string): Response {
    return answer(200, { access_token: `access-${name}`, refresh_token: `refresh-${name}`, expires_in: 3600 });
}

export function signedIn(tokens: Partial<Tokens> = {}): void {
    startSession({ accessToken: 'access-1', refreshToken: 'refresh-1', expiresAt: Date.now() + 60_000, ...tokens });
}

export const account = {
    name: 'Robin Example',
    email: 'robin@example.com',
    timezone: 'Europe/Amsterdam',
    plan: 'free',
    store_alerts: true,
    limits: { products_used: 3, products_max: 10, shops_per_product: 5 },
    history_ranges: [],
    support_email: 'help@example.test',
    billing: {
        can_buy: false,
        product: null,
        base_plans: null,
        play_account_id: null,
        trial_days: null,
        manage_in_play: false,
        pro: { products_max: 250, check_hours: 6, history_days: 365 },
        status: { kind: 'free', date: null, renews: false },
    },
};

export function requestsTo(path: string): RequestInit[] {
    return fetcher.mock.calls.filter(([url]) => new URL(url).pathname === path).map(([, init]) => init);
}

type Reply = unknown | ((init: RequestInit, url: URL) => Response | Promise<Response>);

/**
 * Answers by method and path below `/api/mobile/v1/`, such as `GET me`. A
 * plain value is the body of a 200. Anything else that the app asks fails
 * like a missing connection, so a test sees what it forgot.
 */
export function serve(replies: Record<string, Reply>): void {
    const all: Record<string, Reply> = {
        'GET me': account,
        'GET products': { products: [] },
        'GET notifications': { unread_count: 0, notifications: [] },
        'GET shopping-list': { open_count: 0, crossed_off_count: 0, groups: [] },
        ...replies,
    };

    fetcher.mockImplementation(async (address, init) => {
        const url = new URL(address);
        const path = url.pathname.replace('/api/mobile/v1/', '');
        const reply = all[`${init.method} ${path}`];

        if (reply === undefined) {
            throw new TypeError(`No reply for ${init.method} ${path}`);
        }

        return typeof reply === 'function' ? (reply as (init: RequestInit, url: URL) => Response | Promise<Response>)(init, url) : answer(200, reply);
    });
}

/** What the app sent to a path, newest last. */
export function sentTo(method: string, path: string): unknown[] {
    return requestsTo(`/api/mobile/v1/${path}`)
        .filter((init) => init.method === method)
        .map((init) => (typeof init.body === 'string' ? JSON.parse(init.body) : undefined));
}

export const productId = '0197f1a2-0000-7000-8000-000000000001';

export function summary(changes: Partial<ProductSummary> = {}): ProductSummary {
    return {
        id: productId,
        title: 'Example coffee beans',
        image_url: null,
        currency: 'EUR',
        price_text: '€12.99',
        price_note: '€12.99 /kg',
        best_shop: { id: 'shop-1', name: 'Shop One', host: 'one.example' },
        in_stock: true,
        drop_percent: null,
        below_regular_percent: null,
        shop_count: 1,
        paused: false,
        on_shopping_list: false,
        has_target: false,
        updated_at: null,
        ...changes,
    };
}

export function shop(changes: Partial<ProductShop> = {}): ProductShop {
    return {
        id: 'shop-1',
        name: 'Shop One',
        host: 'one.example',
        price_text: '€12.99',
        unit_price_text: '€12.99 /kg',
        pack_text: '1 kg',
        size_estimated: false,
        bundle_text: null,
        stock: 'in_stock',
        is_best_value: true,
        is_lowest: true,
        kind: 'tracked',
        note: null,
        open_url: 'https://one.example/beans',
        last_checked_at: null,
        ...changes,
    };
}

export function detail(changes: Partial<ProductDetail> = {}): ProductDetail {
    return {
        ...summary(),
        shops: [shop()],
        alert: {
            rules: [{ text: '15% drop (default)', is_target: false, note: null }],
            form: {
                kind: null,
                target: null,
                target_shop_id: null,
                unit: 'g',
                unit_label: '/kg',
                pack_shops: [{ id: 'shop-1', name: 'Shop One', price_text: '€12.99' }],
            },
        },
        ...changes,
    };
}

export function historyRow(at: string, price: number | null, changes: Partial<HistoryRow> = {}): HistoryRow {
    return {
        at,
        price,
        price_text: price === null ? null : `€${price.toFixed(2)}`,
        unit_price: null,
        unit_price_text: null,
        shop: price === null ? null : 'Shop One',
        unit_shop: null,
        bundle_text: null,
        alerted: false,
        ...changes,
    };
}

export function history(rows: HistoryRow[], changes: Partial<History> = {}): History {
    return { range: '90', currency: 'EUR', unit: null, unit_label: null, rows, ...changes };
}

export function listItem(changes: Partial<ListItem> = {}): ListItem {
    return {
        product_id: productId,
        title: 'Example coffee beans',
        image_url: null,
        price_text: '€12.99',
        price_note: '1 kg',
        crossed_off: false,
        listed_at: '2026-12-20T10:00:00Z',
        ...changes,
    };
}

export function alertMessage(changes: Partial<AlertMessage> = {}): AlertMessage {
    return {
        id: 'alert-1',
        title: 'Price drop: Example coffee beans',
        body: null,
        price_text: '€9.99 /kg',
        detail_text: 'Shop One · €9.99 / 1 kg\n↓ 23%',
        product_id: productId,
        image_url: null,
        unread: true,
        at: '2026-12-20T10:00:00Z',
        ...changes,
    };
}
