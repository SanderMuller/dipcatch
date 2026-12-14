import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fakeBrowser } from 'wxt/testing/fake-browser';
import { ApiClient } from '../src/api/client';
import { writeTokens } from '../src/auth/tokens';
import { KnownShops } from '../src/background/knownShops';

type Fetcher = typeof fetch;

const list = (hosts: string[], productPaths: Record<string, string> = {}) => new Response(JSON.stringify({ hosts, product_paths: productPaths }), { status: 200, headers: { 'Content-Type': 'application/json' } });

function setUp(fetcher = vi.fn<Fetcher>(async () => list(['dirk.nl', 'amazon.de']))) {
    return { shops: new KnownShops(new ApiClient('https://dipcatch.test', async () => 'token', fetcher)), fetcher };
}

const signIn = () => writeTokens({ accessToken: 'token', refreshToken: 'refresh', expiresAt: Date.now() + 3_600_000 });

describe('the shops DipCatch reads itself', () => {
    beforeEach(() => {
        fakeBrowser.reset();
        fakeBrowser.permissions.contains = vi.fn(async () => true);
        vi.useRealTimers();
    });

    it('knows no shop before the list arrives, then matches the host with or without www', async () => {
        await signIn();
        const { shops } = setUp();

        expect(await shops.has('www.dirk.nl')).toBe(false);

        await shops.refreshIfStale();

        expect(await shops.has('www.dirk.nl')).toBe(true);
        expect(await shops.has('dirk.nl')).toBe(true);
        expect(await shops.has('amazon.de')).toBe(true);
        expect(await shops.has('aws.amazon.de')).toBe(false);
        expect(await shops.has('shop.example')).toBe(false);
    });

    it('asks once a day, and once for pages that ask together', async () => {
        await signIn();
        const { shops, fetcher } = setUp();

        await Promise.all([shops.refreshIfStale(), shops.refreshIfStale()]);
        await shops.refreshIfStale();
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(fetcher.mock.calls[0]![0]).toBe('https://dipcatch.test/api/extension/v1/shops');

        vi.useFakeTimers({ now: Date.now() + 25 * 60 * 60 * 1000 });
        await shops.refreshIfStale();
        expect(fetcher).toHaveBeenCalledTimes(2);
    });

    it('tells a product page by its address on a shop with a pattern, and nowhere else', async () => {
        await signIn();
        const { shops } = setUp(vi.fn<Fetcher>(async () => list(['amazon.nl', 'dirk.nl'], { 'amazon.nl': '^/(?:[^/]+/)?dp/[A-Z0-9]{10}(?:/|$)' })));
        await shops.refreshIfStale();

        expect(await shops.isProductUrl('https://www.amazon.nl/Lichtsnoer/dp/B000KNFE9E?th=1')).toBe(true);
        expect(await shops.isProductUrl('https://www.amazon.nl/')).toBe(false);
        expect(await shops.isProductUrl('https://www.dirk.nl/boodschappen/x/113861')).toBe(false);
    });

    it('asks again after an update, and uses the stored list meanwhile', async () => {
        await signIn();
        await fakeBrowser.storage.local.set({ 'dipcatch.knownShops': { hosts: ['dirk.nl'], productPaths: {}, fetchedAt: Date.now() } });
        const { shops, fetcher } = setUp(vi.fn<Fetcher>(async () => list(['dirk.nl', 'amazon.nl'], { 'amazon.nl': '^/(?:[^/]+/)?dp/[A-Z0-9]{10}(?:/|$)' })));

        await shops.refreshIfStale();
        expect(fetcher).not.toHaveBeenCalled();

        await shops.expire();
        expect(await shops.has('dirk.nl')).toBe(true);
        await shops.refreshIfStale();
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(await shops.isProductUrl('https://www.amazon.nl/Lichtsnoer/dp/B000KNFE9E')).toBe(true);
    });

    it('reads the server\'s own patterns the way PHP does', async () => {
        // The same cases ExtensionApiTest runs through PCRE.
        const cases = JSON.parse(readFileSync(join(__dirname, '..', '..', 'tests', 'Fixtures', 'extension', 'product-paths.json'), 'utf8')) as Record<string, { pattern: string; matches: string[]; misses: string[] }>;
        await fakeBrowser.storage.local.set({ 'dipcatch.knownShops': { hosts: Object.keys(cases), productPaths: Object.fromEntries(Object.entries(cases).map(([host, { pattern }]) => [host, pattern])), fetchedAt: Date.now() } });
        const { shops } = setUp();

        for (const [host, { matches, misses }] of Object.entries(cases)) {
            for (const path of matches) {
                expect(await shops.isProductUrl(`https://www.${host}${path}`), `${host}${path}`).toBe(true);
            }

            for (const path of misses) {
                expect(await shops.isProductUrl(`https://www.${host}${path}`), `${host}${path}`).toBe(false);
            }
        }
    });

    it('asks nothing for a signed-out user', async () => {
        const { shops, fetcher } = setUp();

        await shops.refreshIfStale();

        expect(fetcher).not.toHaveBeenCalled();
    });

    it('asks nothing while page access is off, even signed in', async () => {
        await signIn();
        fakeBrowser.permissions.contains = vi.fn(async () => false);
        const { shops, fetcher } = setUp();

        await shops.refreshIfStale();

        expect(fetcher).not.toHaveBeenCalled();
    });

    it('waits an hour after a failed ask, so an outage does not cost a request per page', async () => {
        await signIn();
        const failing = vi.fn<Fetcher>().mockResolvedValueOnce(list(['dirk.nl'])).mockRejectedValue(new TypeError('Failed to fetch'));
        const { shops } = setUp(failing);
        await shops.refreshIfStale();

        vi.useFakeTimers({ now: Date.now() + 25 * 60 * 60 * 1000 });
        await shops.refreshIfStale();
        await shops.refreshIfStale();
        expect(failing).toHaveBeenCalledTimes(2);

        vi.setSystemTime(Date.now() + 61 * 60 * 1000);
        await shops.refreshIfStale();
        expect(failing).toHaveBeenCalledTimes(3);
        expect(await shops.has('dirk.nl')).toBe(true);
    });

    it('keeps the old list when DipCatch cannot be reached', async () => {
        await signIn();
        const failing = vi.fn<Fetcher>().mockResolvedValueOnce(list(['dirk.nl'])).mockRejectedValue(new TypeError('Failed to fetch'));
        const { shops } = setUp(failing);
        await shops.refreshIfStale();

        vi.useFakeTimers({ now: Date.now() + 25 * 60 * 60 * 1000 });
        await shops.refreshIfStale();

        expect(await shops.has('dirk.nl')).toBe(true);
    });
});
