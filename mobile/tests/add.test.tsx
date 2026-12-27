import { act, fireEvent, screen, userEvent, waitFor } from '@testing-library/react-native';
import { router } from 'expo-router';
import { getSharedPayloads } from 'expo-sharing';
import { redirectSystemPath } from '../src/app/+native-intent';
import { openSignIn } from '../src/auth/signIn';
import { storedPendingSignIn } from '../src/auth/storage';
import { openScreen } from './openScreen';
import { answer, detail, emptyPhone, history, productId, refusal, sentTo, serve, signedIn, summary, tokenAnswer } from './phone';

const link = 'https://shop.example/beans';
const page = { shop: 'shop.example', title: 'Example beans 1 kg', image_url: null, price: '12.99', price_text: '€12.99', currency: 'EUR', variant_key: null };
const found = { id: productId, title: 'My coffee', image_url: null, currency: 'EUR', price_text: '€13.50', shop_count: 2 };
const quiet = { variant_picked: false, pack_size: null, doubts_same_product: false, tracked_elsewhere: [] };

const preview = (kind: string, products: unknown[] = []) => ({ page, match: { kind, products }, draft: 'draft-1' });
const shopPreview = (changes: object = {}) => ({ page, product: found, notes: quiet, draft: 'shop-draft', ...changes });

function serveAdding(replies: Parameters<typeof serve>[0]): void {
    serve({
        'GET products': { products: [summary({ title: 'My coffee' })] },
        [`GET products/${productId}`]: { product: detail() },
        [`GET products/${productId}/history`]: { history: history([]) },
        ...replies,
    });
}

function refuse(status: number, code: string, message: string, actions: string[] = [], details: object = {}, retryAfter?: string) {
    return () => answer(status, { error: { code, message, actions, details } }, retryAfter === undefined ? {} : { 'Retry-After': retryAfter });
}

function share(text: string): string {
    jest.mocked(getSharedPayloads).mockReturnValueOnce([{ value: text, shareType: 'text' }]);

    return redirectSystemPath({ path: 'eu.dipcatch.app://expo-sharing', initial: true });
}

const press = async (name: string): Promise<void> => userEvent.press(await screen.findByRole('button', { name }));

async function openLink(): Promise<void> {
    await openScreen('/add');
    await userEvent.type(await screen.findByLabelText('Shop link or product name'), link);
    await press('Continue');
}

const isOnProduct = (): Promise<void> => waitFor(() => expect(screen).toHavePathname(`/product/${productId}`));

describe('adding', () => {
    beforeEach(() => {
        emptyPhone();
        signedIn();
    });

    it('tracks a new product under the name that was typed', async () => {
        serveAdding({ 'POST pages/preview': preview('none'), 'POST products': () => answer(201, { product: found }) });
        await openLink();

        const name = await screen.findByLabelText('Name');
        expect(screen.getByText('€12.99')).toBeOnTheScreen();
        await userEvent.clear(name);
        await userEvent.type(name, 'Morning coffee');
        await press('Track this product');

        await isOnProduct();
        expect(sentTo('POST', 'pages/preview')).toEqual([{ url: link, variant_key: null }]);
        expect(sentTo('POST', 'products')).toEqual([{ draft: 'draft-1', title: 'Morning coffee' }]);
    });

    it('opens a product that is tracked already', async () => {
        serveAdding({ 'POST pages/preview': { page: null, match: { kind: 'tracked', products: [found] }, draft: null } });
        await openLink();

        expect(await screen.findByText('You already track this')).toBeOnTheScreen();
        await press('Open product');

        await isOnProduct();
    });

    it('offers a strong match first, and adds the shop at once when there is nothing to say', async () => {
        serveAdding({
            'POST pages/preview': preview('strong', [found]),
            [`POST products/${productId}/shops/preview`]: shopPreview(),
            [`POST products/${productId}/shops`]: () => answer(201, { product: found }),
        });
        await openLink();

        expect(await screen.findByText('You track this product already')).toBeOnTheScreen();
        expect(screen.getByRole('button', { name: 'Track as a new product' })).toBeOnTheScreen();
        await press('Add this shop');

        await isOnProduct();
        expect(sentTo('POST', `products/${productId}/shops`)).toEqual([{ draft: 'shop-draft' }]);
    });

    it('lets the user choose between matches, and shows the notes before it adds', async () => {
        serveAdding({
            'POST pages/preview': preview('choose', [found]),
            [`POST products/${productId}/shops/preview`]: shopPreview({
                page: { ...page, price: '11.00', price_text: '€11.00' },
                notes: { ...quiet, pack_size: { page: { quantity: 500, unit: 'g' }, product: { quantity: 1000, unit: 'g' } }, doubts_same_product: true },
            }),
            [`POST products/${productId}/shops`]: () => answer(201, { product: found }),
        });
        await openLink();

        expect(await screen.findByText('Same as a product you track?')).toBeOnTheScreen();
        await userEvent.press(screen.getByText('My coffee'));

        expect(await screen.findByText('The price on the page is now €11.00.')).toBeOnTheScreen();
        expect(screen.getByText(/^This page sells 500 g\. The shops on this product sell 1000 g\./)).toBeOnTheScreen();
        expect(screen.getByText(/^DipCatch doubts/)).toBeOnTheScreen();
        expect(sentTo('POST', `products/${productId}/shops`)).toEqual([]);
        await press('Add anyway');

        await isOnProduct();
    });

    it('asks before it adds to a product that a tap in a list chose', async () => {
        serveAdding({
            'POST pages/preview': preview('choose', [found]),
            [`POST products/${productId}/shops/preview`]: shopPreview(),
            [`POST products/${productId}/shops`]: () => answer(201, { product: found }),
        });
        await openLink();
        await userEvent.press(await screen.findByText('My coffee'));

        expect(await screen.findByText('It goes to: My coffee')).toBeOnTheScreen();
        expect(sentTo('POST', `products/${productId}/shops`)).toEqual([]);
        await press('Add this shop');

        await isOnProduct();
    });

    it('shows the versions of a page and reads the one that was picked', async () => {
        const variants = [
            { key: 'v1', title: '500 g', price: '7.00', price_text: '€7.00' },
            { key: 'v2', title: '1 kg', price: '12.99', price_text: '€12.99' },
        ];
        serveAdding({
            'POST pages/preview': (init: RequestInit) =>
                String(init.body).includes('v2') ? answer(200, preview('none')) : refuse(422, 'choose_variant', 'Pick one.', ['choose_variant'], { variants })(),
        });
        await openLink();

        await press('1 kg · €12.99');

        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();
        expect(sentTo('POST', 'pages/preview').at(-1)).toEqual({ url: link, variant_key: 'v2' });
    });

    it('reads the page again without asking when the preview is too old, once', async () => {
        serveAdding({ 'POST pages/preview': preview('none'), 'POST products': refuse(422, 'draft_expired', 'Too old.', ['preview_again']) });
        await openLink();

        await userEvent.type(await screen.findByLabelText('Name'), '!');
        await press('Track this product');
        await waitFor(() => expect(sentTo('POST', 'pages/preview')).toHaveLength(2));
        await press('Track this product');

        expect(await screen.findByText('Too old.')).toBeOnTheScreen();
        expect(sentTo('POST', 'products').at(-1)).toEqual({ draft: 'draft-1', title: 'Example beans 1 kg!' });
        expect(sentTo('POST', 'pages/preview')).toHaveLength(2);
        expect(screen.getByRole('button', { name: 'Try again' })).toBeOnTheScreen();
    });

    it('offers a page without a readable price to an existing product, as a link', async () => {
        const unreadable = refuse(422, 'page_unreadable', 'No price on this page.', ['keep_as_link', 'try_again']);
        serveAdding({
            'POST pages/preview': unreadable,
            [`POST products/${productId}/shops/preview`]: unreadable,
            [`POST products/${productId}/shops`]: () => answer(201, { product: found }),
        });
        await openLink();

        expect(await screen.findByText('No price on this page.')).toBeOnTheScreen();
        expect(screen.getByRole('button', { name: 'Try again' })).toBeOnTheScreen();
        expect(screen.queryByRole('button', { name: 'Keep as a link' })).toBeNull();
        await press('Add to a product I already track');
        await userEvent.press(await screen.findByText('My coffee'));
        await press('Keep as a link');

        await isOnProduct();
        expect(sentTo('POST', `products/${productId}/shops`)).toEqual([{ keep_as_link: true, url: link }]);
    });

    it.each([
        ['plan_limit', ['upgrade'], {}, 'Your plan has room for 10 products, and you use them all.'],
        ['not_a_shop', [], { leads: [{ shop: 'Shop One', host: 'one.example' }] }, 'Shop One (one.example)'],
        ['shop_not_servable', [], {}, 'Refused.'],
    ])('explains %s without a button that cannot help', async (code, actions, details, text) => {
        serveAdding({ 'POST pages/preview': refuse(422, code, 'Refused.', actions, details) });
        await openLink();

        expect(await screen.findByText(text)).toBeOnTheScreen();
        expect(screen.queryByRole('button', { name: 'Try again' })).toBeNull();
    });

    it('waits as long as the server asks before another try', async () => {
        serveAdding({ 'POST pages/preview': refuse(429, 'rate_limited', 'Wait a minute.', ['try_again'], {}, '30') });
        await openLink();

        expect(await screen.findByRole('button', { name: 'Try again' })).toBeDisabled();
        await act(async () => jest.advanceTimersByTime(30_000));
        expect(screen.getByRole('button', { name: 'Try again' })).toBeEnabled();
    });

    it('says that the own products cannot be loaded, with another try', async () => {
        serveAdding({ 'GET products': () => answer(500), 'POST pages/preview': preview('none') });
        await openLink();
        await press('Add to a product I already track');

        for (let tries = 0; tries < 4; tries++) {
            await act(async () => jest.advanceTimersByTimeAsync(5_000));
        }

        expect((await screen.findAllByText('DipCatch has a problem. Try again later.')).length).toBeGreaterThan(0);
        expect(screen.getByRole('button', { name: 'Try again' })).toBeOnTheScreen();
    });

    it('ignores the keyboard while it saves', async () => {
        serveAdding({ 'POST pages/preview': preview('none'), 'POST products': () => new Promise(() => undefined) as unknown as Response });
        await openLink();
        await press('Track this product');

        await fireEvent(screen.getByLabelText('Shop link or product name'), 'submitEditing');

        expect(sentTo('POST', 'pages/preview')).toHaveLength(1);
        expect(screen.getByText('Saving')).toBeOnTheScreen();
    });

    it('cancels a page that takes long', async () => {
        serveAdding({ 'POST pages/preview': () => new Promise(() => undefined) as unknown as Response });
        await openLink();

        expect(await screen.findByText('Reading shop.example')).toBeOnTheScreen();
        await press('Cancel');

        expect(screen.queryByText('Reading shop.example')).toBeNull();
        expect(screen.getByRole('button', { name: 'Continue' })).toBeEnabled();
    });

    it('searches by name and leads back to the results', async () => {
        const result = { source: 'bol', title: 'Found beans', shop: 'Shop One', host: 'shop.example', url: link, price_text: '€12.99', pack_text: null, image_url: null };
        serveAdding({ 'GET search': { results: [result], incomplete: true }, 'POST pages/preview': preview('none') });
        await openScreen('/add');
        const field = await screen.findByLabelText('Shop link or product name');

        await userEvent.type(field, 'be');
        await press('Continue');
        expect(screen.getByText('Type at least 3 characters of the product name, or paste a link.')).toBeOnTheScreen();

        await userEvent.type(field, 'ans');
        await press('Continue');
        expect(await screen.findByText('Not every shop answered, so the list may miss some.')).toBeOnTheScreen();
        await userEvent.press(screen.getByText('Found beans'));
        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();

        await press('Back to the results');
        expect(screen.getByText('Shop One · €12.99')).toBeOnTheScreen();
    });

    it('adds a shop to the product it was opened from, after showing the page', async () => {
        serveAdding({
            [`POST products/${productId}/shops/preview`]: shopPreview(),
            [`POST products/${productId}/shops`]: () => answer(201, { product: found }),
        });
        await openScreen(`/product/${productId}`);
        await press('Add a shop');
        await userEvent.type(await screen.findByLabelText('Shop link or product name'), link);
        await press('Continue');

        expect(await screen.findByText('Example beans 1 kg')).toBeOnTheScreen();
        await press('Add this shop');

        await isOnProduct();
        expect(sentTo('POST', 'pages/preview')).toEqual([]);
    });
});

describe('sharing with DipCatch', () => {
    beforeEach(emptyPhone);

    it('reads a shared page at once', async () => {
        signedIn();
        serveAdding({ 'POST pages/preview': preview('none') });
        await openScreen(share(`Example beans ${link}`));

        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();
        expect(sentTo('POST', 'pages/preview')).toEqual([{ url: link, variant_key: null }]);

        await act(async () => router.back());
        expect(screen).toHavePathname('/');
    });

    it('starts over for a second share while the Add screen is open', async () => {
        signedIn();
        serveAdding({ 'POST pages/preview': preview('none') });
        await openScreen(share(link));
        await screen.findByRole('button', { name: 'Track this product' });

        await act(async () => router.navigate(share('https://two.example/tea')));

        await waitFor(() => expect(sentTo('POST', 'pages/preview')).toHaveLength(2));
        expect(sentTo('POST', 'pages/preview').at(-1)).toEqual({ url: 'https://two.example/tea', variant_key: null });
    });

    it('says so when the shared text holds no link', async () => {
        signedIn();
        serveAdding({});
        await openScreen(share('Example beans'));

        expect(await screen.findByText('No shop link found in what you shared.')).toBeOnTheScreen();
    });

    it('goes on with the shared page after signing in', async () => {
        serveAdding({ 'POST pages/preview': preview('none'), 'POST /oauth/token': () => tokenAnswer('1') });
        await openScreen(share(link));
        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();

        await openSignIn();
        await act(async () => router.navigate(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`));

        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();
        await act(async () => router.back());
        expect(screen).toHavePathname('/');
    });

    it('opens a product link after signing in', async () => {
        serveAdding({ 'POST /oauth/token': () => tokenAnswer('1') });
        await openScreen(redirectSystemPath({ path: `https://dipcatch.eu/app/products/${productId}`, initial: true }));
        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();

        await openSignIn();
        await act(async () => router.navigate(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`));

        await isOnProduct();
    });

    it('keeps the shared page for the right redirect when an old one arrives first', async () => {
        serveAdding({ 'POST pages/preview': preview('none'), 'POST /oauth/token': () => tokenAnswer('1') });
        await openScreen(redirectSystemPath({ path: `https://dipcatch.eu/app/products/${productId}`, initial: true }));
        await openSignIn();

        await act(async () => router.navigate('/oauth?code=old&state=old'));
        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        await act(async () => router.navigate(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`));

        await isOnProduct();
    });

    it('comes back to the page and its product when the session is over while adding a shop', async () => {
        signedIn();
        const refusals = { 'POST /oauth/token': () => answer(400, {}), [`POST products/${productId}/shops/preview`]: () => refusal(401, 'unauthenticated') };
        serveAdding(refusals);
        await openScreen(`/add?product=${productId}`);
        await userEvent.type(await screen.findByLabelText('Shop link or product name'), link);
        await press('Continue');
        await screen.findByText('You were signed out. Sign in again.');

        serveAdding({ 'POST /oauth/token': () => tokenAnswer('2'), [`POST products/${productId}/shops/preview`]: shopPreview() });
        await openSignIn();
        await act(async () => router.navigate(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`));

        expect(await screen.findByText('It goes to: My coffee')).toBeOnTheScreen();
    });

    it('comes back to the page when the session turns out to be over', async () => {
        signedIn();
        serveAdding({
            'POST pages/preview': () => refusal(401, 'unauthenticated'),
            'POST /oauth/token': () => answer(400, {}),
        });
        await openScreen(share(link));

        expect(await screen.findByText('You were signed out. Sign in again.')).toBeOnTheScreen();
        serveAdding({ 'POST pages/preview': preview('none'), 'POST /oauth/token': () => tokenAnswer('2') });
        await openSignIn();
        await act(async () => router.navigate(`/oauth?code=code-1&state=${storedPendingSignIn.read()!.state}`));

        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();
    });

    it('starts a new product when the address names something that is no product id', async () => {
        signedIn();
        serveAdding({ 'POST pages/preview': preview('none') });
        await openScreen('/add?product=..%2Fnotifications%2Fread%3F');

        await userEvent.type(await screen.findByLabelText('Shop link or product name'), link);
        await press('Continue');

        expect(await screen.findByRole('button', { name: 'Track this product' })).toBeOnTheScreen();
        expect(sentTo('POST', 'pages/preview')).toHaveLength(1);
    });
});
