import { api } from '../src/api/client';
import { errorText } from '../src/api/errors';
import { shouldRetry } from '../src/api/queryClient';
import { updateRequired } from '../src/api/update';
import { isSignedIn } from '../src/auth/session';
import { language } from '../src/i18n';
import { account, answer, emptyPhone, fetcher, refusal, requestsTo, signedIn, tokenAnswer } from './phone';

const ME = '/api/mobile/v1/me';

describe('API client', () => {
    beforeEach(emptyPhone);

    it('says who asks, in which version and in which language', async () => {
        signedIn();
        language.set('nl');
        fetcher.mockResolvedValueOnce(answer(200, account));

        expect(await api.account()).toEqual(account);
        expect(requestsTo(ME)[0]?.headers).toEqual({
            Accept: 'application/json',
            'Accept-Language': 'nl',
            Authorization: 'Bearer access-1',
            'X-DipCatch-App': 'android/1.4.0/27',
        });
    });

    it('keeps an id inside its own part of the address', async () => {
        signedIn();
        fetcher.mockResolvedValue(answer(200, { product: {} }));

        await api.storeShop('../account?_method=DELETE&x=', 'draft-1');

        expect(fetcher.mock.calls[0]?.[0]).toBe('https://dipcatch.test/api/mobile/v1/products/..%2Faccount%3F_method%3DDELETE%26x%3D/shops');
    });

    it('refreshes once when the server rejects the token of parallel requests', async () => {
        signedIn();
        fetcher.mockImplementation(async (url, init) => {
            if (url.endsWith('/oauth/token')) {
                return tokenAnswer('2');
            }

            const { Authorization } = init.headers as Record<string, string>;

            return Authorization === 'Bearer access-2' ? answer(200, account) : refusal(401, 'unauthenticated');
        });

        expect(await Promise.all([api.account(), api.account(), api.account()])).toEqual([account, account, account]);
        expect(requestsTo('/oauth/token')).toHaveLength(1);
    });

    it('ends the session when the server rejects a fresh token too', async () => {
        signedIn();
        fetcher.mockImplementation(async (url) => (url.endsWith('/oauth/token') ? tokenAnswer('2') : refusal(401, 'unauthenticated')));

        await expect(api.account()).rejects.toMatchObject({ code: 'unauthenticated' });
        expect(isSignedIn()).toBe(false);
    });

    it('does not repeat a request with the token of the next session', async () => {
        signedIn();
        fetcher.mockImplementationOnce(async () => {
            signedIn({ accessToken: 'access-of-another-account' });

            return refusal(401, 'unauthenticated');
        });

        await expect(api.account()).rejects.toMatchObject({ code: 'unauthenticated' });
        expect(requestsTo(ME)).toHaveLength(1);
        expect(isSignedIn()).toBe(true);
    });

    it('asks for an update when the server no longer serves this version', async () => {
        signedIn();
        fetcher.mockResolvedValueOnce(refusal(426, 'app_outdated'));

        await expect(api.account()).rejects.toMatchObject({ code: 'app_outdated' });
        expect(updateRequired.get()).toBe(true);
        expect(isSignedIn()).toBe(true);
    });

    it('calls a missing answer offline', async () => {
        signedIn();
        fetcher.mockRejectedValueOnce(new TypeError('Network request failed'));
        await expect(api.account()).rejects.toMatchObject({ code: 'offline', status: 0 });

        fetcher.mockResolvedValueOnce(new Response('<html>Log in to this network</html>'));
        await expect(api.account()).rejects.toMatchObject({ code: 'offline' });
    });

    it('gives up on a server that does not answer in time', async () => {
        jest.useFakeTimers();
        signedIn();
        fetcher.mockImplementationOnce(
            (_url, init) => new Promise((_resolve, reject) => init.signal?.addEventListener('abort', () => reject(new Error('Aborted')))),
        );

        const request = expect(api.account()).rejects.toMatchObject({ code: 'timeout' });
        await jest.advanceTimersByTimeAsync(20_000);
        await request;
        jest.useRealTimers();
    });

    it('keeps the words of the server, except for codes that it words for the browser extension', async () => {
        signedIn();
        fetcher.mockResolvedValueOnce(new Response(JSON.stringify({ error: { code: 'rate_limited', message: 'Wait a minute.' } }), { status: 429, headers: { 'Retry-After': '60' } }));
        const limited = await api.account().catch((error: unknown) => error);

        expect(limited).toMatchObject({ code: 'rate_limited', retryAfter: 60, actions: [], details: {} });
        expect(errorText(limited)).toBe('Wait a minute.');

        fetcher.mockResolvedValueOnce(refusal(403, 'missing_scope', 'This sign-in cannot be used by the extension.'));
        const scope = await api.account().catch((error: unknown) => error);

        expect(errorText(scope)).toBe('This sign-in no longer works. Sign out and sign in again.');
    });

    it('tries a failure on the way again, and a refusal never', async () => {
        signedIn();
        fetcher.mockResolvedValueOnce(new Response('<html>Bad gateway</html>', { status: 502 }));
        const failure = await api.account().catch((error: Error) => error);
        fetcher.mockResolvedValueOnce(refusal(422, 'invalid_input'));
        const refused = await api.account().catch((error: Error) => error);

        expect(shouldRetry(0, failure as Error)).toBe(true);
        expect(shouldRetry(2, failure as Error)).toBe(false);
        expect(shouldRetry(0, refused as Error)).toBe(false);
    });
});
