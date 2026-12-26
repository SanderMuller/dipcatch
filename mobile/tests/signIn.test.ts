import { openAuthSessionAsync } from 'expo-web-browser';
import { challengeFor } from '../src/auth/pkce';
import { isSignedIn } from '../src/auth/session';
import { finishSignIn, openSignIn } from '../src/auth/signIn';
import { signOut } from '../src/auth/signOut';
import { storedPendingSignIn, storedTokens } from '../src/auth/storage';
import { answer, emptyPhone, fetcher, requestsTo, signedIn, tokenAnswer } from './phone';

const browser = openAuthSessionAsync as jest.Mock;

function pending() {
    return storedPendingSignIn.read()!;
}

describe('PKCE', () => {
    it('makes the challenge of the example in RFC 7636', async () => {
        expect(await challengeFor('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')).toBe('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
    });
});

describe('sign-in', () => {
    beforeEach(emptyPhone);

    afterEach(() => jest.useRealTimers());

    it('opens the sign-in page with a challenge that belongs to the kept verifier', async () => {
        await openSignIn();

        const [url, redirectUri] = browser.mock.calls[0] as [string, string];
        const asked = new URL(url);

        expect(asked.origin + asked.pathname).toBe('https://dipcatch.test/oauth/authorize');
        expect(Object.fromEntries(asked.searchParams)).toEqual({
            client_id: 'client-1',
            redirect_uri: 'eu.dipcatch.app://oauth',
            response_type: 'code',
            scope: 'mobile:use',
            state: pending().state,
            code_challenge: await challengeFor(pending().verifier),
            code_challenge_method: 'S256',
        });
        expect(redirectUri).toBe('eu.dipcatch.app://oauth');
        expect(pending().verifier).toMatch(/^[0-9a-f]{96}$/);
    });

    it('makes a new verifier and state each time', async () => {
        await openSignIn();
        const first = pending();
        await openSignIn();

        expect(pending().verifier).not.toBe(first.verifier);
        expect(pending().state).not.toBe(first.state);
    });

    it('trades the redirect for a session', async () => {
        await openSignIn();
        const { state, verifier } = pending();
        fetcher.mockResolvedValueOnce(tokenAnswer('1'));

        expect(await finishSignIn({ code: 'code-1', state })).toBe('signedIn');
        expect(storedTokens.read()).toMatchObject({ accessToken: 'access-1', refreshToken: 'refresh-1' });
        expect(storedPendingSignIn.read()).toBeNull();
        expect(Object.fromEntries(new URLSearchParams(String(requestsTo('/oauth/token')[0]?.body)))).toEqual({
            client_id: 'client-1',
            grant_type: 'authorization_code',
            redirect_uri: 'eu.dipcatch.app://oauth',
            code_verifier: verifier,
            code: 'code-1',
        });
    });

    it('exchanges the code once when the browser and the route both have the redirect', async () => {
        browser.mockImplementationOnce(async () => {
            const url = `eu.dipcatch.app://oauth?code=code-1&state=${pending().state}`;
            void finishSignIn({ code: 'code-1', state: pending().state });

            return { type: 'success', url };
        });
        fetcher.mockResolvedValueOnce(tokenAnswer('1'));

        await openSignIn();

        expect(isSignedIn()).toBe(true);
        expect(fetcher).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['another state', { code: 'code-1', state: 'forged' }],
        ['no state', { code: 'code-1' }],
    ])('exchanges nothing for a redirect with %s, and still waits for the right one', async (_name, redirect) => {
        await openSignIn();

        expect(await finishSignIn(redirect)).toBe('ignored');
        expect(fetcher).not.toHaveBeenCalled();

        fetcher.mockResolvedValueOnce(tokenAnswer('1'));
        expect(await finishSignIn({ code: 'code-2', state: pending().state })).toBe('signedIn');
    });

    it('finishes a sign-in within the hour, and not after it', async () => {
        jest.useFakeTimers();
        await openSignIn();
        jest.advanceTimersByTime(59 * 60 * 1000);
        fetcher.mockResolvedValueOnce(tokenAnswer('1'));
        expect(await finishSignIn({ code: 'code-1', state: pending().state })).toBe('signedIn');

        emptyPhone();
        await openSignIn();
        jest.advanceTimersByTime(61 * 60 * 1000);
        expect(await finishSignIn({ code: 'code-1', state: pending().state })).toBe('ignored');
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('stays signed out when the user taps Cancel or the server refuses the code', async () => {
        await openSignIn();
        expect(await finishSignIn({ error: 'access_denied', state: pending().state })).toBe('refused');

        await openSignIn();
        fetcher.mockResolvedValueOnce(answer(400, { error: 'invalid_grant' }));
        expect(await finishSignIn({ code: 'code-1', state: pending().state })).toBe('refused');
        expect(isSignedIn()).toBe(false);
    });

    it.each([
        ['signs in', () => tokenAnswer('1')],
        ['is refused', () => answer(400, { error: 'invalid_grant' })],
    ])('leaves a newer attempt alone when an older one %s late', async (_name, respondWith) => {
        await openSignIn();
        let respond: (response: Response) => void = () => undefined;
        fetcher.mockReturnValueOnce(new Promise((resolve) => (respond = resolve)));
        const older = finishSignIn({ code: 'code-1', state: pending().state });

        await openSignIn();
        const newer = pending();
        respond(respondWith());

        expect(await older).toBe('ignored');
        expect(isSignedIn()).toBe(false);
        expect(storedPendingSignIn.read()).toEqual(newer);
    });

    it('can try the same redirect again after a network error', async () => {
        await openSignIn();
        const redirect = { code: 'code-1', state: pending().state };
        fetcher.mockRejectedValueOnce(new TypeError('Network request failed'));
        await expect(finishSignIn(redirect)).rejects.toMatchObject({ code: 'offline' });

        fetcher.mockResolvedValueOnce(tokenAnswer('1'));
        expect(await finishSignIn(redirect)).toBe('signedIn');
    });
});

describe('sign-out', () => {
    beforeEach(emptyPhone);

    it('ends the token on the server and wipes the phone', async () => {
        signedIn();
        fetcher.mockResolvedValueOnce(answer(204));

        await signOut();

        expect(requestsTo('/api/mobile/v1/token')[0]?.method).toBe('DELETE');
        expect(isSignedIn()).toBe(false);
        expect(storedTokens.read()).toBeNull();
    });

    it('leaves a session alone that started in the meantime', async () => {
        signedIn();
        fetcher.mockImplementationOnce(async () => {
            signedIn({ accessToken: 'access-of-another-account' });

            return answer(204);
        });

        await signOut();

        expect(storedTokens.read()).toMatchObject({ accessToken: 'access-of-another-account' });
    });

    it('works without a connection', async () => {
        signedIn();
        fetcher.mockRejectedValue(new TypeError('Network request failed'));

        await signOut();

        expect(isSignedIn()).toBe(false);
    });
});
