import { ApiClient } from '../src/api/client';
import { ApiError } from '../src/api/errors';

function json(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json', ...headers } });
}

describe('ApiClient', () => {
    it('sends the bearer token past the browser cache and reads the answer', async () => {
        const fetcher = vi.fn(async () => json({ name: 'Alex' }));
        const client = new ApiClient('https://dipcatch.test', async () => 'token-1', fetcher);

        await expect(client.me()).resolves.toEqual({ name: 'Alex' });
        expect(fetcher).toHaveBeenCalledWith('https://dipcatch.test/api/extension/v1/me', expect.objectContaining({
            headers: expect.objectContaining({ Authorization: 'Bearer token-1' }),
            cache: 'no-store',
        }));
    });

    it('refreshes the token once after a 401, then gives up', async () => {
        const tokens = vi.fn(async (force: boolean) => (force ? 'fresh' : 'stale'));
        const fetcher = vi.fn()
            .mockResolvedValueOnce(json({ error: { code: 'unauthenticated', message: 'x', actions: [], details: {} } }, 401))
            .mockResolvedValueOnce(json({ name: 'Alex' }));
        const client = new ApiClient('https://dipcatch.test', tokens, fetcher);

        await expect(client.me()).resolves.toEqual({ name: 'Alex' });
        expect(tokens).toHaveBeenLastCalledWith(true);
        expect(fetcher).toHaveBeenCalledTimes(2);
    });

    it('gives up when the refreshed token is refused too', async () => {
        const tokens = vi.fn(async () => 't');
        const refused = () => json({ error: { code: 'unauthenticated', message: 'x', actions: [], details: {} } }, 401);
        const fetcher = vi.fn(async () => refused());
        const client = new ApiClient('https://dipcatch.test', tokens, fetcher);

        await expect(client.me()).rejects.toMatchObject({ code: 'unauthenticated' });
        expect(fetcher).toHaveBeenCalledTimes(2);
        expect(tokens).toHaveBeenCalledTimes(2);
    });

    it('turns an error body into an ApiError with its code, actions and wait', async () => {
        const client = new ApiClient('https://dipcatch.test', async () => 't', async () => json(
            { error: { code: 'rate_limited', message: 'Wait.', actions: ['try_again'], details: {} } },
            429,
            { 'Retry-After': '12' },
        ));

        const error = await client.previewPage('https://shop.test/p').catch((caught: unknown) => caught);

        expect(error).toBeInstanceOf(ApiError);
        expect(error).toMatchObject({ code: 'rate_limited', actions: ['try_again'], retryAfter: 12, status: 429 });
    });

    it('reports a body in another shape as a server error', async () => {
        const client = new ApiClient('https://dipcatch.test', async () => 't', async () => new Response('<html>Bad gateway</html>', { status: 502 }));

        await expect(client.me()).rejects.toMatchObject({ code: 'server_error', status: 502 });
    });

    it('reports a request that got no answer as offline', async () => {
        const client = new ApiClient('https://dipcatch.test', async () => 't', async () => {
            throw new TypeError('Failed to fetch');
        });

        await expect(client.me()).rejects.toMatchObject({ code: 'offline' });
    });

    it('gives up after 20 seconds and reports a server problem, not offline', async () => {
        const client = new ApiClient('https://dipcatch.test', async () => 't', async (_url, init) => {
            expect(init?.signal).toBeInstanceOf(AbortSignal);
            throw new DOMException('The operation timed out.', 'TimeoutError');
        });

        await expect(client.me()).rejects.toMatchObject({ code: 'server_error' });
    });

    it('does not send a request without a session', async () => {
        const fetcher = vi.fn();
        const client = new ApiClient('https://dipcatch.test', async () => null, fetcher);

        await expect(client.me()).rejects.toMatchObject({ code: 'unauthenticated' });
        expect(fetcher).not.toHaveBeenCalled();
    });
});
