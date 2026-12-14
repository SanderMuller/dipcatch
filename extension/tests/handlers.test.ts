import { fakeBrowser } from 'wxt/testing/fake-browser';
import { ApiClient } from '../src/api/client';
import { createHandlers } from '../src/background/handlers';
import { HostCache } from '../src/background/hostCache';
import type { KnownShops } from '../src/background/knownShops';
import { PreviewCache } from '../src/background/previewCache';
import { PAGE_ACCESS, hideHost } from '../src/settings/store';
import { readTokens, writeTokens } from '../src/auth/tokens';

vi.mock('../src/auth/session', async (importOriginal) => ({
    ...(await importOriginal<typeof import('../src/auth/session')>()),
    signIn: vi.fn(async () => {
        const tokens = await import('../src/auth/tokens');
        await tokens.writeTokens({ accessToken: 'token-2', refreshToken: 'refresh-2', expiresAt: Date.now() + 3_600_000 });
    }),
}));

function json(body: unknown): Response {
    return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
}

const onHost = {
    pages: [{ product_id: 'p-1', product_title: 'Lamp', path: '/p/lamp', query: '', variant_key: null }],
};

type Fetcher = typeof fetch;

function setUp(fetcher = vi.fn<Fetcher>(async () => json(onHost)), knownHosts: string[] = [], productUrls: RegExp | null = null) {
    const setBadge = vi.fn(async () => undefined);
    const api = new ApiClient('https://dipcatch.test', async () => 'token', fetcher);
    const hosts = new HostCache();
    const knownShops = {
        has: vi.fn(async (host: string) => knownHosts.includes(host.replace(/^www\./, ''))),
        isProductUrl: vi.fn(async (url: string) => productUrls?.test(url) ?? false),
        refreshIfStale: vi.fn(async () => undefined),
        expire: vi.fn(async () => undefined),
    } as unknown as KnownShops;
    const onPageAccessChanged = vi.fn(async () => undefined);
    const handlers = createHandlers({ api, hosts, knownShops, previews: new PreviewCache(), setBadge, onPageAccessChanged });

    return { handlers, setBadge, fetcher, hosts, knownShops, onPageAccessChanged };
}

const signIn = () => writeTokens({ accessToken: 'token', refreshToken: 'refresh', expiresAt: Date.now() + 3_600_000 });

/** The page the tab shows when the background sets its badge. */
const tabShows = (url: string) => {
    fakeBrowser.tabs.get = vi.fn(async () => ({ url })) as never;
};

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
        // A tab whose address the background cannot see.
        fakeBrowser.tabs.get = vi.fn(async () => ({})) as never;
    });

    it('answers without waiting for the shop list to come back', async () => {
        const { handlers, knownShops } = setUp();
        vi.mocked(knownShops.refreshIfStale).mockReturnValue(new Promise(() => undefined));

        expect(await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7)).toEqual({ showHandle: true, found: true });
    });

    it('answers a product page at once, without asking DipCatch', async () => {
        await signIn();
        const { handlers, setBadge, fetcher } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7);

        expect(answer).toEqual({ showHandle: true, found: true });
        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('marks nothing tracked when page access was turned off during the host lookup', async () => {
        await signIn();
        fakeBrowser.permissions.contains = vi.fn().mockResolvedValueOnce(true).mockResolvedValue(false);
        const { handlers, setBadge } = setUp();

        const answer = await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7);

        expect(answer).toEqual({ tracked: false });
        expect(setBadge).not.toHaveBeenCalled();
    });

    it('asks nothing once page access is off, for a page script still running', async () => {
        await signIn();
        fakeBrowser.permissions.contains = vi.fn(async () => false);
        const { handlers, fetcher, knownShops } = setUp();

        expect(await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7)).toEqual({ showHandle: false, found: false });
        expect(await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7)).toEqual({ tracked: false });
        expect(fetcher).not.toHaveBeenCalled();
        expect(knownShops.refreshIfStale).not.toHaveBeenCalled();
    });

    it('shows no badge and no handle on a page that is not a product', async () => {
        await signIn();
        const { handlers, setBadge } = setUp();

        const answer = await handlers['page:detected']({ url: 'https://shop.test/about', isProduct: false }, 7);

        expect(answer).toEqual({ showHandle: false, found: false });
        expect(setBadge).toHaveBeenCalledWith(7, 'none', null);
    });

    it('shows the handle on every page of a shop DipCatch reads itself, without the product badge', async () => {
        await signIn();
        const { handlers, setBadge, knownShops } = setUp(undefined, ['dirk.nl']);

        const answer = await handlers['page:detected']({ url: 'https://www.dirk.nl/boodschappen', isProduct: false }, 7);

        expect(answer).toEqual({ showHandle: true, found: false });
        expect(setBadge).toHaveBeenCalledWith(7, 'none', null);
        expect(knownShops.refreshIfStale).toHaveBeenCalled();
    });

    it('takes a product page from the shop\'s product address when its markup has no product data', async () => {
        await signIn();
        const { handlers, setBadge } = setUp(undefined, ['amazon.nl'], /amazon\.nl\/dp\//);

        const answer = await handlers['page:detected']({ url: 'https://www.amazon.nl/dp/B000KNFE9E', isProduct: false }, 7);

        expect(answer).toEqual({ showHandle: true, found: true });
        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
    });

    it('keeps a known shop hidden when the user hid it', async () => {
        await signIn();
        await hideHost('dirk.nl');
        const { handlers } = setUp(undefined, ['dirk.nl']);

        expect(await handlers['page:detected']({ url: 'https://www.dirk.nl/boodschappen', isProduct: false }, 7)).toEqual({ showHandle: false, found: false });
    });

    it('marks a tracked product page, and asks about the host only, once', async () => {
        await signIn();
        const { handlers, setBadge, fetcher } = setUp();
        tabShows('https://www.shop.test/p/lamp/');

        const trackedPage = await handlers['page:tracked']({ url: 'https://www.shop.test/p/lamp/' }, 7);
        const otherPage = await handlers['page:tracked']({ url: 'https://www.shop.test/p/other' }, 7);

        expect(trackedPage).toEqual({ tracked: true });
        expect(otherPage).toEqual({ tracked: false });
        expect(setBadge).toHaveBeenCalledTimes(1);
        expect(setBadge).toHaveBeenCalledWith(7, 'tracked', 'Lamp');
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(fetcher.mock.calls[0]![0]).toBe('https://dipcatch.test/api/extension/v1/tracked?host=www.shop.test');
    });

    it('sends nothing for a signed-out user', async () => {
        const { handlers, fetcher } = setUp();

        expect(await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7)).toEqual({ tracked: false });
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('keeps the badge but no handle on a hidden site', async () => {
        await signIn();
        await hideHost('www.shop.test');
        const { handlers, setBadge } = setUp();
        tabShows('https://shop.test/p/lamp');

        expect(await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7)).toEqual({ showHandle: false, found: true });
        await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7);

        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
        expect(setBadge).toHaveBeenCalledWith(7, 'tracked', 'Lamp');
    });

    it('leaves the badge alone when the tab shows another page by the time detection answers', async () => {
        const { handlers, setBadge } = setUp();
        tabShows('https://shop.test/p/other');

        expect(await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7)).toEqual({ showHandle: true, found: true });
        expect(setBadge).not.toHaveBeenCalled();
    });

    it('leaves the badge alone when the tab moved to another page during the lookup', async () => {
        await signIn();
        const { handlers, setBadge } = setUp();
        tabShows('https://shop.test/p/other');

        expect(await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7)).toEqual({ tracked: true });
        expect(setBadge).not.toHaveBeenCalled();
    });

    it('sets no badge when page access was turned off during the list lookup', async () => {
        const { handlers, setBadge, knownShops } = setUp();
        vi.mocked(knownShops.isProductUrl).mockImplementation(async () => {
            fakeBrowser.permissions.contains = vi.fn(async () => false);

            return true;
        });

        await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: false }, 7);

        expect(setBadge).not.toHaveBeenCalled();
    });

    it('asks again when a save lands during the lookup, so the old answer cannot undo it', async () => {
        await signIn();
        let answerFirst: (response: Response) => void = () => undefined;
        const fetcher = vi.fn<Fetcher>()
            .mockImplementationOnce(() => new Promise<Response>((resolve) => {
                answerFirst = resolve;
            }))
            .mockImplementation(async (url) => (String(url).includes('tracked') ? json(onHost) : json({ product: { id: 'p-1' } })));
        const { handlers } = setUp(fetcher);

        const before = handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, null);
        await vi.waitFor(() => expect(fetcher).toHaveBeenCalledTimes(1));
        await handlers['api:storeProduct']({ draft: 'd', title: null, host: 'shop.test' }, 7).catch(() => undefined);
        answerFirst(json({ pages: [] }));

        expect(await before).toEqual({ tracked: true });
        expect(await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, null)).toEqual({ tracked: true });
    });

    it('keeps the product dot when the lookup fails', async () => {
        await signIn();
        const { handlers, setBadge } = setUp(vi.fn<Fetcher>(async () => {
            throw new TypeError('Failed to fetch');
        }));

        expect(await handlers['page:detected']({ url: 'https://shop.test/p/lamp', isProduct: true }, 7)).toEqual({ showHandle: true, found: true });
        expect(await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7)).toEqual({ tracked: false });
        expect(setBadge).toHaveBeenCalledTimes(1);
        expect(setBadge).toHaveBeenCalledWith(7, 'product', null);
    });

    it('asks again after a save on that host', async () => {
        await signIn();
        const product = { id: 'p-2', title: 'Lamp', image_url: null, currency: 'EUR', cheapest_price: null, shop_count: 1, url: '', next_steps_url: '' };
        const fetcher = vi.fn<Fetcher>(async (url) => json(String(url).includes('tracked') ? onHost : product));
        const { handlers } = setUp(fetcher);

        await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7);
        await handlers['api:storeProduct']({ draft: 'd', title: null, host: 'shop.test' }, null);
        await handlers['page:tracked']({ url: 'https://shop.test/p/lamp' }, 7);

        expect(fetcher.mock.calls.filter(([url]) => String(url).includes('tracked'))).toHaveLength(2);
    });
});

describe('page previews in the background', () => {
    const preview = { page: { shop: 'Shop', title: 'Lamp', image_url: null, price: '9.99', currency: 'EUR', variant_key: null }, match: { kind: 'none', products: [] }, draft: 'd' };
    const unreadable = () => new Response(JSON.stringify({ error: { code: 'page_unreadable', message: 'x', actions: [] } }), { status: 422, headers: { 'Content-Type': 'application/json' } });
    const previewCalls = (fetcher: ReturnType<typeof vi.fn<Fetcher>>) => fetcher.mock.calls.filter(([url]) => String(url).includes('pages/preview')).length;

    beforeEach(async () => {
        fakeBrowser.reset();
        await signIn();
    });

    it('answers the same page again from storage, and reads it again when asked fresh', async () => {
        const fetcher = vi.fn<Fetcher>(async () => json(preview));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        expect(await handlers['api:previewPage'](request, 7)).toEqual(preview);
        expect(await handlers['api:previewPage'](request, 7)).toEqual(preview);
        expect(previewCalls(fetcher)).toBe(1);

        await handlers['api:previewPage']({ ...request, fresh: true }, 7);
        expect(previewCalls(fetcher)).toBe(2);
    });

    it('keeps a lasting refusal, but asks again after a passing fault', async () => {
        const fetcher = vi.fn<Fetcher>(async () => unreadable());
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/', variantKey: null };

        await expect(handlers['api:previewPage'](request, 7)).rejects.toMatchObject({ code: 'page_unreadable' });
        await expect(handlers['api:previewPage'](request, 7)).rejects.toMatchObject({ code: 'page_unreadable' });
        expect(previewCalls(fetcher)).toBe(1);

        const offline = vi.fn<Fetcher>(async () => {
            throw new TypeError('Failed to fetch');
        });
        const second = setUp(offline);
        const other = { url: 'https://shop.test/p/other', variantKey: null };
        await expect(second.handlers['api:previewPage'](other, 7)).rejects.toMatchObject({ code: 'offline' });
        await expect(second.handlers['api:previewPage'](other, 7)).rejects.toMatchObject({ code: 'offline' });
        expect(offline.mock.calls.filter(([url]) => String(url).includes('pages/preview')).length).toBe(2);
    });

    it('reads a page again after a save on that host, whether the save worked or not', async () => {
        const fetcher = vi.fn<Fetcher>(async (url) => (String(url).includes('pages/preview') ? json(preview) : unreadable()));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        await expect(handlers['api:storeProduct']({ draft: 'd', title: null, host: 'shop.test' }, 7)).rejects.toBeTruthy();
        await handlers['api:previewPage'](request, 7);

        expect(previewCalls(fetcher)).toBe(2);
    });

    it('answers nothing from storage once the session is gone', async () => {
        const fetcher = vi.fn<Fetcher>(async () => json(preview));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        await fakeBrowser.storage.local.remove('dipcatch.tokens');
        await handlers['api:previewPage'](request, 7);

        // Asked again, where a real client without a token answers `unauthenticated`.
        expect(previewCalls(fetcher)).toBe(2);
    });

    it('drops an answer that arrives after the user signed out', async () => {
        let answer: (response: Response) => void = () => undefined;
        const fetcher = vi.fn<Fetcher>(async (url) => (String(url).includes('pages/preview')
            ? new Promise<Response>((resolve) => {
                answer = resolve;
            })
            : json({})));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        const pending = handlers['api:previewPage'](request, 7);
        await vi.waitFor(() => expect(previewCalls(fetcher)).toBe(1));
        await handlers['auth:signOut']({}, null);
        await signIn();
        answer(json(preview));
        await pending;

        fetcher.mockImplementation(async () => json(preview));
        await handlers['api:previewPage'](request, 7);
        expect(previewCalls(fetcher)).toBe(2);
    });

    it('keeps a variant question apart from the answer for the chosen variant', async () => {
        const variants = [{ key: 'red', label: 'Red' }];
        const fetcher = vi.fn<Fetcher>()
            .mockResolvedValueOnce(new Response(JSON.stringify({ error: { code: 'choose_variant', message: 'x', actions: [], details: { variants } } }), { status: 422, headers: { 'Content-Type': 'application/json' } }))
            .mockResolvedValueOnce(json(preview));
        const { handlers } = setUp(fetcher);
        const url = 'https://shop.test/p/shirt';

        await expect(handlers['api:previewPage']({ url, variantKey: null }, 7)).rejects.toMatchObject({ code: 'choose_variant' });
        expect(await handlers['api:previewPage']({ url, variantKey: 'red' }, 7)).toEqual(preview);
        await expect(handlers['api:previewPage']({ url, variantKey: null }, 7)).rejects.toMatchObject({ code: 'choose_variant', details: { variants } });
        expect(previewCalls(fetcher)).toBe(2);
    });

    it('reads a page again once the stored answer is ten minutes old', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const fetcher = vi.fn<Fetcher>(async () => json(preview));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        vi.advanceTimersByTime(9 * 60 * 1000);
        await handlers['api:previewPage'](request, 7);
        expect(previewCalls(fetcher)).toBe(1);

        vi.advanceTimersByTime(60 * 1000 + 1000);
        await handlers['api:previewPage'](request, 7);
        expect(previewCalls(fetcher)).toBe(2);
        vi.useRealTimers();
    });

    it('drops an answer that arrives after a save on any host', async () => {
        let answer: (response: Response) => void = () => undefined;
        const fetcher = vi.fn<Fetcher>(async (url) => (String(url).includes('pages/preview')
            ? new Promise<Response>((resolve) => {
                answer = resolve;
            })
            : json({ product: { id: 'p-1' } })));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        const pending = handlers['api:previewPage'](request, 7);
        await vi.waitFor(() => expect(previewCalls(fetcher)).toBe(1));
        await handlers['api:storeProduct']({ draft: 'd', title: null, host: 'shop.test' }, 7).catch(() => undefined);
        answer(json(preview));
        await pending;

        fetcher.mockImplementation(async () => json(preview));
        await handlers['api:previewPage'](request, 7);
        expect(previewCalls(fetcher)).toBe(2);
    });

    it('forgets the saved shop with or without www, and keeps other shops', async () => {
        const fetcher = vi.fn<Fetcher>(async (url) => (String(url).includes('pages/preview') ? json(preview) : json({})));
        const { handlers } = setUp(fetcher);
        const shopPage = { url: 'https://www.shop.test/p/lamp', variantKey: null };
        const otherPage = { url: 'https://other.test/p/x', variantKey: null };

        await handlers['api:previewPage'](shopPage, 7);
        await handlers['api:storeShop']({ productId: 'p-1', draft: 'd', host: 'shop.test' }, 7).catch(() => undefined);
        await handlers['api:previewPage'](otherPage, 7);
        await handlers['api:previewPage'](shopPage, 7);
        await handlers['api:previewPage'](otherPage, 7);

        expect(previewCalls(fetcher)).toBe(3);
    });

    it('forgets every stored answer at sign-in, after a session that ended without a sign-out', async () => {
        const fetcher = vi.fn<Fetcher>(async (url) => (String(url).includes('pages/preview') ? json(preview) : json({ name: 'Sam' })));
        const { handlers, knownShops } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        await fakeBrowser.storage.local.remove('dipcatch.tokens');
        await handlers['auth:signIn']({}, null);
        await handlers['api:previewPage'](request, 7);

        expect(previewCalls(fetcher)).toBe(2);
        expect(knownShops.refreshIfStale).toHaveBeenCalled();
    });

    it('forgets every stored answer when the server refused the session', async () => {
        const fetcher = vi.fn<Fetcher>(async (url) => {
            if (String(url).endsWith('/me')) {
                await fakeBrowser.storage.local.remove('dipcatch.tokens');

                return new Response(JSON.stringify({ error: { code: 'unauthenticated', message: 'x', actions: [] } }), { status: 401, headers: { 'Content-Type': 'application/json' } });
            }

            return json(preview);
        });
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        expect(await handlers['auth:status']({}, null)).toEqual({ signedIn: false, account: null });
        await signIn();
        await handlers['api:previewPage'](request, 7);

        expect(previewCalls(fetcher)).toBe(2);
    });

    it('forgets every stored answer when the user signs out', async () => {
        const fetcher = vi.fn<Fetcher>(async () => json(preview));
        const { handlers } = setUp(fetcher);
        const request = { url: 'https://shop.test/p/lamp', variantKey: null };

        await handlers['api:previewPage'](request, 7);
        await handlers['auth:signOut']({}, null);
        await signIn();
        await handlers['api:previewPage'](request, 7);

        expect(previewCalls(fetcher)).toBe(2);
    });
});

describe('turning page access off from the handle', () => {
    beforeEach(() => {
        fakeBrowser.reset();
    });

    it('removes the permission and has the background reconcile the page script', async () => {
        const remove = vi.fn(async () => true);
        fakeBrowser.permissions.remove = remove;
        const { handlers, onPageAccessChanged } = setUp();

        await handlers['settings:pageAccessOff']({}, 7);

        expect(remove).toHaveBeenCalledWith(PAGE_ACCESS);
        expect(onPageAccessChanged).toHaveBeenCalledWith(false);
    });
});
