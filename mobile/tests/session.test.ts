import { Image } from 'expo-image';
import { keptQuery } from '../src/api/keptQuery';
import { queryClient } from '../src/api/queryClient';
import { accessToken, endSession, isSignedIn } from '../src/auth/session';
import { storedTokens } from '../src/auth/storage';
import { readCache, writeCache } from '../src/db/cache';
import { answer, emptyPhone, fetcher, signedIn, tokenAnswer } from './phone';

const expired = { expiresAt: Date.now() - 1000 };

describe('session', () => {
    beforeEach(emptyPhone);

    it('gives a valid token without asking the server', async () => {
        signedIn();

        expect(await accessToken()).toBe('access-1');
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('refreshes an expired token and keeps the new one', async () => {
        signedIn(expired);
        fetcher.mockResolvedValueOnce(tokenAnswer('2'));

        expect(await accessToken()).toBe('access-2');
        expect(storedTokens.read()).toMatchObject({ accessToken: 'access-2', refreshToken: 'refresh-2' });

        const [url, init] = fetcher.mock.calls[0]!;
        expect(url).toBe('https://dipcatch.test/oauth/token');
        expect(Object.fromEntries(new URLSearchParams(String(init.body)))).toEqual({
            client_id: 'client-1',
            grant_type: 'refresh_token',
            refresh_token: 'refresh-1',
            scope: 'mobile:use',
        });
    });

    it('refreshes once for callers at the same time', async () => {
        signedIn(expired);
        fetcher.mockResolvedValueOnce(tokenAnswer('2'));

        expect(await Promise.all([accessToken(), accessToken(), accessToken('access-1')])).toEqual(['access-2', 'access-2', 'access-2']);
        expect(fetcher).toHaveBeenCalledTimes(1);
    });

    it('does not refresh for a rejected token that was replaced already', async () => {
        signedIn({ accessToken: 'access-2' });

        expect(await accessToken('access-1')).toBe('access-2');
        expect(fetcher).not.toHaveBeenCalled();
    });

    it.each([400, 401])('ends the session when the refresh gets a %i', async (status) => {
        signedIn(expired);
        writeCache('me', { name: 'Robin' });
        fetcher.mockResolvedValueOnce(answer(status, { error: 'invalid_grant' }));

        expect(await accessToken()).toBeNull();
        expect(isSignedIn()).toBe(false);
        expect(storedTokens.read()).toBeNull();
        expect(readCache('me')).toBeUndefined();
    });

    it.each([
        ['there is no connection', () => Promise.reject(new TypeError('Network request failed'))],
        ['the server has a problem', () => Promise.resolve(answer(503))],
        ['a public network answers with its own page', () => Promise.resolve(new Response('<html></html>'))],
    ])('keeps the session when %s', async (_reason, respond) => {
        signedIn(expired);
        fetcher.mockImplementationOnce(respond);

        await expect(accessToken()).rejects.toThrow();
        expect(isSignedIn()).toBe(true);
        expect(storedTokens.read()).toMatchObject({ refreshToken: 'refresh-1' });

        fetcher.mockResolvedValueOnce(tokenAnswer('2'));
        expect(await accessToken()).toBe('access-2');
    });

    it('does not bring a session back when a refresh ends after signing out', async () => {
        signedIn(expired);
        let respond: (response: Response) => void = () => undefined;
        fetcher.mockReturnValueOnce(new Promise((resolve) => (respond = resolve)));

        const token = accessToken();
        endSession({ byServer: false });
        respond(tokenAnswer('2'));

        expect(await token).toBeNull();
        expect(storedTokens.read()).toBeNull();
    });

    it('does not keep an answer that arrives after signing out', async () => {
        signedIn();
        let respond: (value: string) => void = () => undefined;
        const query = queryClient.fetchQuery(keptQuery('me', () => new Promise<string>((resolve) => (respond = resolve))));
        await Promise.resolve();

        endSession({ byServer: false });
        respond('late');
        await query.catch(() => undefined);

        expect(readCache('me')).toBeUndefined();
    });

    it('removes the kept pictures when somebody signs out', () => {
        signedIn();
        const clearDisk = jest.spyOn(Image, 'clearDiskCache');
        const clearMemory = jest.spyOn(Image, 'clearMemoryCache');

        endSession({ byServer: false });

        expect(clearDisk).toHaveBeenCalledTimes(1);
        expect(clearMemory).toHaveBeenCalledTimes(1);
    });

    it('starts a new session without the data of the last one', () => {
        signedIn();
        writeCache('me', { name: 'Robin' });

        signedIn({ accessToken: 'access-other' });

        expect(readCache('me')).toBeUndefined();
    });
});
