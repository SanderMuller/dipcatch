import { fireEvent, render, screen, waitFor } from '@testing-library/preact';
import { ApiError } from '../src/api/errors';
import { TrackPanel } from '../src/ui/TrackPanel';
import { apiError, fakeSender, preview, product, signedIn } from './fakes';

const URL = 'https://www.shop.test/p/1';

function renderPanel(sender: ReturnType<typeof fakeSender>, openUrl = vi.fn(), pageHasProduct: boolean | null = null) {
    render(<TrackPanel url={URL} sender={sender} openUrl={openUrl} pageHasProduct={pageHasProduct} />);

    return openUrl;
}

describe('TrackPanel', () => {
    it('offers sign-in when signed out', async () => {
        renderPanel(fakeSender({ 'auth:status': [{ signedIn: false, account: null }], 'api:previewPage': [apiError('unauthenticated', ['sign_in'])] }));

        expect(await screen.findByText('Sign in to DipCatch to track this page.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Sign in' })).toBeTruthy();
    });

    it('shows the product as the page states it until DipCatch answers', async () => {
        let answer: (value: unknown) => void = () => undefined;
        const sender = (async (type: string) => {
            if (type === 'api:previewPage') {
                return new Promise((resolve) => {
                    answer = resolve;
                });
            }

            return signedIn;
        }) as never;
        render(<TrackPanel url={URL} sender={sender} openUrl={vi.fn()} localPage={{ title: 'Lamp Ranarp', image: null, price: '39.00', currency: 'EUR', lang: 'sv' }} />);

        expect(await screen.findByText('Lamp Ranarp')).toBeTruthy();
        // The shop's language, so a screen reader says the title right.
        expect(screen.getByText('Lamp Ranarp').getAttribute('lang')).toBe('sv');
        expect(screen.getByText('Checking with DipCatch…')).toBeTruthy();
        expect(screen.queryByRole('button')).toBeNull();

        answer(preview('none'));

        expect(await screen.findByRole('button', { name: 'Track as a new product' })).toBeTruthy();
        expect(screen.queryByText('Checking with DipCatch…')).toBeNull();
    });

    it('tells the popup after a sign-in from the panel', async () => {
        const onSignedIn = vi.fn();
        const sender = fakeSender({ 'auth:status': [{ signedIn: false, account: null }], 'auth:signIn': [signedIn], 'api:previewPage': [apiError('unauthenticated', ['sign_in']), preview('none')] });
        render(<TrackPanel url={URL} sender={sender} openUrl={vi.fn()} onSignedIn={onSignedIn} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Sign in' }));

        await waitFor(() => expect(onSignedIn).toHaveBeenCalledTimes(1));
    });

    it('tracks a new product and links to the next steps', async () => {
        const saved = product({ id: 'p-new' });
        const openUrl = renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('none')], 'api:storeProduct': [saved] }));

        fireEvent.click(await screen.findByRole('button', { name: 'Track as a new product' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Find more shops and set alerts' }));

        expect(openUrl).toHaveBeenCalledWith(saved.next_steps_url);
    });

    it('tells the drawer once the page is saved, so the handle can show its check mark', async () => {
        const onSaved = vi.fn();
        render(<TrackPanel url={URL} sender={fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('none')], 'api:storeProduct': [product({ id: 'p-new' })] })} openUrl={vi.fn()} onSaved={onSaved} />);

        fireEvent.click(await screen.findByRole('button', { name: 'Track as a new product' }));

        await waitFor(() => expect(onSaved).toHaveBeenCalledTimes(1));
    });

    it('shows a tracked page with a link to it, and no add button', async () => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('tracked', [product()])] }));

        expect(await screen.findByText('You already track this page')).toBeTruthy();
        expect(screen.getByText(/119.00/)).toBeTruthy();
        expect(screen.getByText('2 shops')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Add this shop' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Open in DipCatch' })).toBeTruthy();
    });

    it('waits for a choice before it continues', async () => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('choose', [product(), product({ id: 'p-2', title: 'Airfryer Essential' })])] }));

        const next = (await screen.findByRole('button', { name: 'Continue' })) as HTMLButtonElement;
        expect(next.disabled).toBe(true);

        fireEvent.click(screen.getByLabelText('New product'));

        await waitFor(() => expect(next.disabled).toBe(false));
    });

    it('offers to add an unreadable page by hand when no product was chosen', async () => {
        const openUrl = renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError('page_unreadable', ['keep_as_link', 'try_again'])] }));

        expect(await screen.findByText('DipCatch could not read a price on this page.')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Add it by hand in DipCatch' }));

        expect(openUrl).toHaveBeenCalledWith(signedIn.account.add_product_url);
    });

    it.each(['page_unreadable', 'shop_refuses_reading'] as const)('says no product was found when %s comes back for a page without product data', async (code) => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError(code, ['keep_as_link', 'try_again'])] }), vi.fn(), false);

        expect(await screen.findByText('DipCatch could not detect a product on this page.')).toBeTruthy();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it.each(['offline', 'server_error'] as const)('keeps Try again for %s on a page without product data', async (code) => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError(code, ['try_again'])] }), vi.fn(), false);

        expect(await screen.findByRole('button', { name: 'Try again' })).toBeTruthy();
        expect(screen.queryByText('DipCatch could not detect a product on this page.')).toBeNull();
    });

    it('reads the page afresh on Try again, past the stored answer', async () => {
        const sender = fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError('page_unreadable', ['try_again']), preview('none')] });
        renderPanel(sender);

        fireEvent.click(await screen.findByRole('button', { name: 'Try again' }));

        expect(await screen.findByRole('button', { name: 'Track as a new product' })).toBeTruthy();
        expect(sender.calls.filter((call) => call.type === 'api:previewPage').map((call) => (call.payload as { fresh: boolean }).fresh)).toEqual([false, true]);
    });

    it('adds the hand-entry button once the account arrives after the refusal', async () => {
        let answerStatus: (value: typeof signedIn) => void = () => undefined;
        const sender = (async (type: string) => {
            if (type === 'auth:status') {
                return new Promise((resolve) => {
                    answerStatus = resolve;
                });
            }

            throw apiError('page_unreadable', ['keep_as_link', 'try_again']);
        }) as never;
        render(<TrackPanel url={URL} sender={sender} openUrl={vi.fn()} />);

        expect(await screen.findByText('DipCatch could not read a price on this page.')).toBeTruthy();
        // Let every render the refusal caused finish, so only the account can bring the button.
        await new Promise((resolve) => setTimeout(resolve, 100));
        expect(screen.queryByRole('button', { name: 'Add it by hand in DipCatch' })).toBeNull();

        answerStatus(signedIn);

        expect(await screen.findByRole('button', { name: 'Add it by hand in DipCatch' })).toBeTruthy();
    });

    it('keeps the way forward when the read for a chosen product fails on a page without product data', async () => {
        renderPanel(fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [apiError('page_unreadable', ['keep_as_link', 'try_again'])],
        }), vi.fn(), false);

        fireEvent.click(await screen.findByRole('button', { name: 'Add this shop' }));

        expect(await screen.findByRole('button', { name: 'Try again' })).toBeTruthy();
        expect(screen.queryByText('DipCatch could not detect a product on this page.')).toBeNull();
    });

    it('keeps the price message on a page whose data shows a product', async () => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [apiError('page_unreadable', ['keep_as_link', 'try_again'])] }), vi.fn(), true);

        expect(await screen.findByText('DipCatch could not read a price on this page.')).toBeTruthy();
    });

    it('offers Pro at the plan limit', async () => {
        const openUrl = renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [preview('none')], 'api:storeProduct': [apiError('plan_limit', ['upgrade'])] }));

        fireEvent.click(await screen.findByRole('button', { name: 'Track as a new product' }));
        fireEvent.click(await screen.findByRole('button', { name: 'See Pro' }));

        expect(openUrl).toHaveBeenCalledWith(signedIn.account.pricing_url);
    });

    it('holds Try again until the wait is over', async () => {
        const limited = new ApiError('rate_limited', 'Wait.', 429, ['try_again'], {}, 30);
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [limited] }));

        const retry = (await screen.findByRole('button', { name: 'Try again' })) as HTMLButtonElement;

        expect(retry.disabled).toBe(true);
    });

    it('lets Try again work once the wait is over', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const limited = new ApiError('rate_limited', 'Wait.', 429, ['try_again'], {}, 2);
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [limited] }));

        const retry = (await screen.findByRole('button', { name: 'Try again' })) as HTMLButtonElement;
        await vi.advanceTimersByTimeAsync(2_100);

        await waitFor(() => expect(retry.disabled).toBe(false));
        vi.useRealTimers();
    });

    it('offers to open the product when the page is already on it', async () => {
        const openUrl = renderPanel(fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [apiError('duplicate', ['open_in_dipcatch'])],
        }));

        fireEvent.click(await screen.findByRole('button', { name: 'Add this shop' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Open in DipCatch' }));

        expect(openUrl).toHaveBeenCalledWith(expect.stringMatching(/\/app\/products\/p-1$/));
    });

    it('offers a fresh read when a stale draft comes back a second time', async () => {
        renderPanel(fakeSender({
            'auth:status': [signedIn],
            'api:previewPage': [preview('strong', [product()])],
            'api:previewShop': [apiError('draft_expired', ['preview_again']), apiError('draft_expired', ['preview_again'])],
        }));

        fireEvent.click(await screen.findByRole('button', { name: 'Add this shop' }));

        expect(await screen.findByRole('button', { name: 'Try again' })).toBeTruthy();
    });

    it('shows the offline state with a way to try again', async () => {
        renderPanel(fakeSender({ 'auth:status': [signedIn], 'api:previewPage': [ApiError.offline()] }));

        expect(await screen.findByText('DipCatch cannot be reached.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Try again' })).toBeTruthy();
    });
});
