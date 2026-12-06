import { fakeBrowser } from 'wxt/testing/fake-browser';
import { ApiClient } from '../src/api/client';
import { createHandlers } from '../src/background/handlers';
import { HostCache } from '../src/background/hostCache';
import { readTokens, writeTokens } from '../src/auth/tokens';
import { hideHost } from '../src/settings/store';

function json(body: unknown): Response {
    return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
}

const onHost = {
    pages: [{ product_id: 'p-1', product_title: 'Lamp', path: '/p/lamp', query: '', variant_key: null }],
};

type Fetcher = typeof fetch;

function setUp(fetcher = vi.fn<Fetcher>(async () => json(onHost))) {
    const setBadge = vi.fn(async () => undefined);
    const api = new ApiClient('https://dipcatch.test', async () => 'token', fetcher);
    const hosts = new HostCache();
    const handlers = createHandlers({ api, hosts, setBadge, onPageAccessChanged: async () => undefined });

    return { handlers, setBadge, fetcher, hosts };
}

const signIn = () => writeTokens({ accessToken: 'token', refreshToken: 'refresh', expiresAt: Date.now() + 3_600_000 });

describe('signing out', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('forgets the session here even when DipCatch cannot be reached', async () => {
        await signIn();
        const { handlers } = setUp(vi.fn<Fetcher>(async () => {
            throw new TypeError('Failed to fetch');
        }));

        await handlers['auth:signOut']({}, null);

        expect(await readTokens()).toBeNull();
    });
});

describe('page detection in the background', () => {
    beforeEach(() => {
        fakeBrowser.reset();
        fakeBrowser.permissions.contains = vi.fn(async () => true);
    });

    it('shows nothing when page access was turned off during the host lookup', async () => {
        await signIn();
        fakeBrowser.permissions.contains = vi.fn().mockResolvedValueOnce(true).mockResolvedValue(false);
        const { handlers, setBadge } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(answer).toEqual({ showButton: false });
        expect(setBadge).not.toHaveBeenCalled();
    });

    it('asks nothing once page access is off, for a page script still running', async () => {
        await signIn();
        fakeBrowser.permissions.contains = vi.fn(async () => false);
        const { handlers, fetcher } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(answer).toEqual({ showButton: false });
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('shows no badge and asks nothing on a page that is not a product', async () => {
        await signIn();
        const { handlers, setBadge, fetcher } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/about', isProduct: false }, 7);

        expect(answer).toEqual({ showButton: false });
        expect(setBadge).toHaveBeenCalledWith(7, 'none', null);
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('marks a tracked product page, and asks about the host only, once', async () => {
        await signIn();
        const { handlers, setBadge, fetcher } = setUp();

        await handlers['page:detected']({ url: 'https://www.shop.test/p/lamp/', isProduct: true }, 7);
        await handlers['page:detected']({ url: 'https://www.shop.test/p/other', isProduct: true }, 7);

        expect(setBadge).toHaveBeenNthCalledWith(1, 7, 'tracked', 'Lamp');
        expect(setBadge).toHaveBeenNthCalledWith(2, 7, 'product', null);
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(fetcher.mock.calls[0]![0]).toBe('https://dipcatch.test/api/extension/v1/tracked?host=www.shop.test');
    });

    it('sends nothing for a signed-out user and shows the product dot', async () => {
        const { handlers, setBadge, fetcher } = setUp();

        await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('keeps the badge but no button on a hidden site', async () => {
        await signIn();
        await hideHost('www.shop.test');
        const { handlers, setBadge } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(answer.showButton).toBe(false);
        expect(setBadge).toHaveBeenCalledWith(7, 'tracked', 'Lamp');
    });

    it('still shows the product dot when the lookup fails', async () => {
        await signIn();
        const { handlers, setBadge } = setUp(vi.fn<Fetcher>(async () => {
            throw new TypeError('Failed to fetch');
        }));

        const answer = await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(answer).toEqual({ showButton: true });
        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
    });

    it('asks again after a save on that host', async () => {
        await signIn();
        const product = { id: 'p-2', title: 'Lamp', image_url: null, currency: 'EUR', cheapest_price: null, shop_count: 1, url: '', next_steps_url: '' };
        const fetcher = vi.fn<Fetcher>(async (url) => json(String(url).includes('tracked') ? onHost : product));
        const { handlers } = setUp(fetcher);

        await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);
        await handlers['api:storeProduct']({ draft: 'd', title: null, host: 'shop.test' }, null);
        await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(fetcher.mock.calls.filter(([url]) => String(url).includes('tracked'))).toHaveLength(2);
    });
});
