import { fakeBrowser } from 'wxt/testing/fake-browser';
import { accessToken, signIn } from '../src/auth/session';
import { readTokens, writeTokens } from '../src/auth/tokens';

vi.mock('../src/shared/config', () => ({ config: { apiUrl: 'https://dipcatch.test', clientId: 'client-1', scope: 'extension:use' } }));

const fetcher = vi.fn<typeof fetch>();

function tokenResponse(status: number, body: unknown = {}): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

const expired = { accessToken: 'old', refreshToken: 'refresh-1', expiresAt: Date.now() - 1000 };

describe('session', () => {
    beforeEach(() => {
        fakeBrowser.reset();
        fetcher.mockReset();
        vi.stubGlobal('fetch', fetcher);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns a valid token without asking the server', async () => {
        await writeTokens({ accessToken: 'live', refreshToken: 'r', expiresAt: Date.now() + 60_000 });

        expect(await accessToken()).toBe('live');
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('refreshes an expired token and stores the new one', async () => {
        await writeTokens(expired);
        fetcher.mockResolvedValueOnce(tokenResponse(200, { access_token: 'new', refresh_token: 'refresh-2', expires_in: 3600 }));

        expect(await accessToken()).toBe('new');
        expect(await readTokens()).toMatchObject({ accessToken: 'new', refreshToken: 'refresh-2' });
        expect(String(fetcher.mock.calls[0]![1]?.body)).toContain('grant_type=refresh_token');
    });

    it('refreshes once when two callers find the token expired at the same time', async () => {
        await writeTokens(expired);
        fetcher.mockResolvedValueOnce(tokenResponse(200, { access_token: 'new', refresh_token: 'refresh-2', expires_in: 3600 }));

        expect(await Promise.all([accessToken(), accessToken()])).toEqual(['new', 'new']);
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(await readTokens()).toMatchObject({ refreshToken: 'refresh-2' });
    });

    it('ends the session when the server refuses the refresh token, as after a revoke', async () => {
        await writeTokens(expired);
        fetcher.mockResolvedValueOnce(tokenResponse(400, { error: 'invalid_grant' }));

        expect(await accessToken()).toBeNull();
        expect(await readTokens()).toBeNull();
    });

    it('ends the session when there is no refresh token', async () => {
        await writeTokens({ ...expired, refreshToken: null });

        expect(await accessToken()).toBeNull();
        expect(await readTokens()).toBeNull();
    });

    it('keeps the session when the token endpoint cannot be reached', async () => {
        await writeTokens(expired);
        fetcher.mockResolvedValueOnce(tokenResponse(503));

        await expect(accessToken()).rejects.toThrow();
        expect(await readTokens()).toEqual(expired);
    });

    it('signs in with PKCE and stores the tokens', async () => {
        fakeBrowser.identity.getRedirectURL = () => 'https://abc.chromiumapp.org/';
        fakeBrowser.identity.launchWebAuthFlow = async ({ url }) => {
            const asked = new URL(url);
            expect(asked.searchParams.get('code_challenge_method')).toBe('S256');

            return `https://abc.chromiumapp.org/?code=code-1&state=${asked.searchParams.get('state')}`;
        };
        fetcher.mockResolvedValueOnce(tokenResponse(200, { access_token: 'a', refresh_token: 'r', expires_in: 3600 }));

        await signIn();

        expect(await readTokens()).toMatchObject({ accessToken: 'a' });
        expect(String(fetcher.mock.calls[0]![1]?.body)).toContain('code_verifier=');
    });

    it('refuses a redirect that carries another state', async () => {
        fakeBrowser.identity.getRedirectURL = () => 'https://abc.chromiumapp.org/';
        fakeBrowser.identity.launchWebAuthFlow = async () => 'https://abc.chromiumapp.org/?code=code-1&state=forged';

        await expect(signIn()).rejects.toThrow('Sign-in did not finish.');
        expect(fetcher).not.toHaveBeenCalled();
        expect(await readTokens()).toBeNull();
    });
});
