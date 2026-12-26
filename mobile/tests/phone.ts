import { queryClient } from '../src/api/queryClient';
import { updateRequired } from '../src/api/update';
import { endSession, startSession } from '../src/auth/session';
import type { Tokens } from '../src/auth/storage';
import { language } from '../src/i18n';

export const fetcher = jest.fn<Promise<Response>, [string, RequestInit]>();

/** A phone with the app just installed, and a server that answers what a test tells it to. */
export function emptyPhone(): void {
    endSession({ byServer: false });
    jest.requireMock<{ values: Map<string, string> }>('expo-secure-store').values.clear();
    queryClient.clear();
    language.set('en');
    updateRequired.set(false);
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
    billing: {
        can_buy: false,
        product: null,
        base_plans: null,
        play_account_id: null,
        trial_days: null,
        manage_in_play: false,
        status: { kind: 'free', date: null, renews: false },
    },
};

export function requestsTo(path: string): RequestInit[] {
    return fetcher.mock.calls.filter(([url]) => new URL(url).pathname === path).map(([, init]) => init);
}
