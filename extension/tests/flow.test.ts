import { TrackFlow, type Sender } from '../src/ui/flow';
import { apiError, fakeSender, page, preview, product, shopPreview, signedIn } from './fakes';

const URL = 'https://www.shop.test/p/1';

describe('TrackFlow', () => {
    it('asks a signed-out user to sign in when the read comes back unauthenticated', async () => {
        const sender = fakeSender({ 'auth:status': [{ signedIn: false, account: null }], 'api:previewPage': [apiError('unauthenticated', ['sign_in'])] });
        const flow = new TrackFlow(URL, sender);

        await flow.start();

        expect(flow.state).toEqual({ kind: 'signedOut', failed: false });
    });

    it('asks for sign-in when the server refused the session, whatever answer came first', async () => {
        let answerStatus: (value: { signedIn: boolean; account: null }) => void = () => undefined;
        const sender = (async (type: string) => {
            if (type === 'auth:status') {
                return new Promise((resolve) => {
                    answerStatus = resolve;
                });
            }

            return preview('none');
        }) as unknown as Sender;
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        expect(flow.state.kind).toBe('preview');

        answerStatus({ signedIn: false, account: null });
        await vi.waitFor(() => expect(flow.state).toEqual({ kind: 'signedOut', failed: false }));
    });

    it('keeps the sign-in step when the page read answers after the refusal', async () => {
        let answerPreview: (value: unknown) => void = () => undefined;
        const sender = (async (type: string) => {
            if (type === 'auth:status') {
                return { signedIn: false, account: null };
            }

            return new Promise((resolve) => {
                answerPreview = resolve;
            });
        }) as unknown as Sender;
        const flow = new TrackFlow(URL, sender);

        const started = flow.start();
        await vi.waitFor(() => expect(flow.state).toEqual({ kind: 'signedOut', failed: false }));
        answerPreview(preview('none'));
        await started;

        expect(flow.state).toEqual({ kind: 'signedOut', failed: false });
    });

    it('starts the page read without waiting for the account', async () => {
        let answerStatus: (value: { signedIn: boolean; account: null }) => void = () => undefined;
        const calls: string[] = [];
        const sender = (async (type: string) => {
            calls.push(type);

            if (type === 'auth:status') {
                return new Promise((resolve) => {
                    answerStatus = resolve;
                });
            }

            return preview('none');
        }) as unknown as Sender;
        const flow = new TrackFlow(URL, sender);

        await flow.start();

        expect(calls).toEqual(['auth:status', 'api:previewPage']);
        expect(flow.state.kind).toBe('preview');
        answerStatus({ signedIn: true, account: null });
    });

    it('shows a failed sign-in with a way to try again', async () => {
        const sender = fakeSender({ 'auth:status': [{ signedIn: false, account: null }], 'auth:signIn': [apiError('server_error')] });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.signIn();

        expect(flow.state).toEqual({ kind: 'signedOut', failed: true });
    });

    it('previews the page and tracks it as a new product', async () => {
        const saved = product({ id: 'p-new' });
        const sender = fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('none')], 'api:storeProduct': [saved] });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        expect(flow.state.kind).toBe('preview');

        await flow.trackAsNew('draft-new', 'My name');

        expect(flow.state).toEqual({ kind: 'saved', product: saved });
        expect(sender.calls.at(-1)).toEqual({ type: 'api:storeProduct', payload: { draft: 'draft-new', title: 'My name', host: 'shop.test' } });
    });

    it('adds the shop at once when the second read raises nothing and shows the same price', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [shopPreview()],
            'api:storeShop': [product({ shop_count: 3 })],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');

        expect(flow.state.kind).toBe('saved');
        expect(sender.calls.map((call) => call.type)).toEqual(['auth:status', 'api:previewPage', 'api:previewShop', 'api:storeShop']);
    });

    it('stops to show the notes when the second read differs', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [shopPreview({ page: page({ price: '99.00' }) })],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');

        expect(flow.state).toMatchObject({ kind: 'notes', priceChanged: true });
    });

    it('stops to show a pack-size note', async () => {
        const notes = { variant_picked: false, pack_size: { page: { quantity: 500, unit: 'g' }, product: { quantity: 250, unit: 'g' } }, doubts_same_product: false, tracked_elsewhere: [] };
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('choose', [product()])],
            'api:previewShop': [shopPreview({ notes })],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');

        expect(flow.state).toMatchObject({ kind: 'notes', priceChanged: false });
    });

    it('keeps the variant chosen for a shop when the user tries again', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [apiError('server_error', ['try_again']), apiError('server_error', ['try_again'])],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.chooseVariant('red', 'p-1');
        await flow.addTo('p-1');

        expect(sender.calls.at(-1)).toEqual({ type: 'api:previewShop', payload: { productId: 'p-1', url: URL, variantKey: 'red' } });
    });

    it('adds the shop on "Add anyway" with the draft of the second read', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [shopPreview({ page: page({ price: '99.00' }), draft: 'draft-second' })],
            'api:storeShop': [product()],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');
        await flow.confirmShop('p-1', 'draft-second');

        expect(flow.state.kind).toBe('saved');
        expect(sender.calls.at(-1)).toEqual({ type: 'api:storeShop', payload: { productId: 'p-1', draft: 'draft-second', host: 'shop.test' } });
    });

    it('reads the shop again once when its draft went stale', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [shopPreview()],
            'api:storeShop': [apiError('draft_expired', ['preview_again']), product()],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');

        expect(sender.calls.filter((call) => call.type === 'api:previewShop')).toHaveLength(2);
        expect(flow.state.kind).toBe('saved');
    });

    it('reads the page again once when the draft went stale, then shows the error', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('none')],
            'api:storeProduct': [apiError('draft_expired', ['preview_again'])],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.trackAsNew('draft-new', null);

        expect(sender.calls.filter((call) => call.type === 'api:previewPage').map((call) => (call.payload as { fresh: boolean }).fresh)).toEqual([false, true]);
        expect(flow.state.kind).toBe('preview');

        await flow.trackAsNew('draft-new', null);

        expect(flow.state).toMatchObject({ kind: 'error', error: { code: 'draft_expired' } });
    });

    it('asks for a variant, then reads the page with it', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [apiError('choose_variant', ['choose_variant'], { variants: [{ key: 'red', title: 'Red', price: '10.00' }] }), preview('none')],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        expect(flow.state).toMatchObject({ kind: 'variant', productId: null, variants: [{ key: 'red' }] });

        await flow.chooseVariant('red', null);

        expect(sender.calls.at(-1)).toEqual({ type: 'api:previewPage', payload: { url: URL, variantKey: 'red', fresh: false } });
        expect(flow.state.kind).toBe('preview');
    });

    it('signs out the popup when the session is gone', async () => {
        const sender = fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError('unauthenticated')] });
        const flow = new TrackFlow(URL, sender);

        await flow.start();

        expect(flow.state).toEqual({ kind: 'signedOut', failed: false });
    });

    it('keeps an unreadable page as a link on the chosen product', async () => {
        const sender = fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [apiError('page_unreadable', ['keep_as_link', 'try_again'])],
            'api:keepAsLink': [product()],
        });
        const flow = new TrackFlow(URL, sender);

        await flow.start();
        await flow.addTo('p-1');
        expect(flow.state).toMatchObject({ kind: 'error', productId: 'p-1', error: { actions: ['keep_as_link', 'try_again'] } });

        await flow.keepAsLink('p-1');

        expect(flow.state.kind).toBe('saved');
    });
});
