import { act, fireEvent, screen, userEvent, waitFor } from '@testing-library/react-native';
import { renderRouter } from 'expo-router/testing-library';
import { Alert, Linking } from 'react-native';
import { queryClient } from '../src/api/queryClient';
import { readCache, writeCache } from '../src/db/cache';
import { account, answer, detail, emptyPhone, fetcher, history, historyRow, productId, refusal, sentTo, serve, shop, signedIn, summary } from './phone';

const path = `products/${productId}`;
const anHourAgo = Date.now() - 60 * 60 * 1000;
const rows = [historyRow('2026-12-01T00:00:00Z', 9), historyRow('2026-12-10T00:00:00Z', 7, { alerted: true }), historyRow('2026-12-20T00:00:00Z', 8)];

function serveProduct(replies: Parameters<typeof serve>[0] = {}, product = detail()): void {
    serve({
        'GET products': { products: [summary()] },
        [`GET ${path}`]: { product },
        [`GET ${path}/history`]: { history: history(rows) },
        ...replies,
    });
}

/** Presses the last button of the question that the app asks. */
function confirmQuestions(): jest.SpyInstance {
    return jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.at(-1)?.onPress?.());
}

const press = async (name: string): Promise<void> => userEvent.press(await screen.findByRole('button', { name }));

describe('products', () => {
    beforeEach(() => {
        emptyPhone();
        signedIn();
    });

    it('searches and sorts the list, and opens a product', async () => {
        const other = summary({ id: '0197f1a2-0000-7000-8000-000000000002', title: 'Example tea', drop_percent: 20, paused: true, in_stock: false });
        serveProduct({ 'GET products': { products: [summary(), other] } });
        await renderRouter('./src/app');

        expect((await screen.findAllByText(/^Example/)).map((title) => title.children[0])).toEqual(['Example tea', 'Example coffee beans']);
        expect(screen.getByText('20% down')).toBeOnTheScreen();
        expect(screen.getByText('Paused')).toBeOnTheScreen();
        expect(screen.getByText('Sold out')).toBeOnTheScreen();

        await userEvent.press(screen.getByRole('radio', { name: 'Name A-Z' }));
        expect(screen.getAllByText(/^Example/)[0]).toHaveTextContent('Example coffee beans');

        await userEvent.type(screen.getByLabelText('Search your products'), 'milk');
        expect(screen.getByText('No product matches “milk”.')).toBeOnTheScreen();

        await userEvent.clear(screen.getByLabelText('Search your products'));
        await userEvent.press(screen.getByText('Example coffee beans'));
        expect(screen).toHavePathname(`/product/${productId}`);
    });

    it('offers to add a product when there are none', async () => {
        serve({});
        await renderRouter('./src/app');

        expect(await screen.findByText('No products yet')).toBeOnTheScreen();
        await press('Add product');
        expect(screen).toHavePathname('/add');
    });

    it('shows the kept products without a connection', async () => {
        writeCache('products', [summary()], anHourAgo);
        fetcher.mockRejectedValue(new TypeError('Network request failed'));
        await renderRouter('./src/app');

        expect(await screen.findByText(/^Offline\. Prices from /)).toBeOnTheScreen();
        expect(screen.getByText('Example coffee beans')).toBeOnTheScreen();
    });

    it('shows a product with its chart, shops and alert', async () => {
        const open = jest.spyOn(Linking, 'openURL').mockResolvedValue();
        serveProduct({}, detail({ shops: [shop(), shop({ id: 'shop-2', name: 'Shop Two', is_best_value: false, is_lowest: false, stock: 'out_of_stock', note: 'Not in the comparison' })] }));
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        const chart = await screen.findByRole('image');
        expect(chart).toHaveAccessibleName(/^Lowest €7\.00 \(.*10.*\)\. Highest €9\.00 \(.*1.*\)\. Last €8\.00\.$/);
        expect(screen.getByText('15% drop (default)')).toBeOnTheScreen();
        expect(screen.getByText('Not in the comparison')).toBeOnTheScreen();

        await fireEvent(chart, 'layout', { nativeEvent: { layout: { width: 200 } } });
        expect(screen.getByText('Alert sent')).toBeOnTheScreen();
        await fireEvent(chart, 'responderGrant', { nativeEvent: { locationX: 195 } });
        expect(screen.getByText(/20.*: €8\.00, Shop One/)).toBeOnTheScreen();

        await userEvent.press(screen.getByRole('button', { name: 'Open Shop Two' }));
        expect(open).toHaveBeenCalledWith('https://one.example/beans');
    });

    it('loads another range of the ones the plan has', async () => {
        serveProduct({
            'GET me': {
                ...account,
                history_ranges: [
                    { key: '30', label: '30 days', available: true },
                    { key: '90', label: '90 days', available: true },
                    { key: 'all', label: 'All time', available: false },
                ],
            },
        });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await userEvent.press(await screen.findByRole('radio', { name: '30 days' }));

        await waitFor(() => expect(fetcher.mock.calls.some(([url]) => url.endsWith('/history?range=30'))).toBe(true));
        expect(screen.queryByRole('radio', { name: 'All time' })).toBeNull();
    });

    it('says that a product is gone and takes it off the phone', async () => {
        writeCache('products', [summary()], anHourAgo);
        writeCache(`product/${productId}`, detail(), anHourAgo);
        serve({ [`GET ${path}`]: () => refusal(404, 'not_found') });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        expect(await screen.findByText('This product no longer exists')).toBeOnTheScreen();
        expect(readCache('products')?.data).toEqual([]);

        fetcher.mockRejectedValue(new TypeError('Network request failed'));
        await act(async () => void queryClient.invalidateQueries());
        await act(async () => jest.advanceTimersByTimeAsync(10_000));
        expect(screen.getByText('This product no longer exists')).toBeOnTheScreen();

        await press('To your products');
        expect(screen).toHavePathname('/');
    });

    it('pauses, renames, and removes a shop', async () => {
        confirmQuestions();
        serveProduct({
            [`PATCH ${path}`]: (init: RequestInit) => answer(200, { product: detail(JSON.parse(String(init.body))) }),
            [`DELETE ${path}/shops/shop-1`]: { product: detail({ shops: [] }) },
        });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await press('Pause');
        expect(await screen.findByText('Paused. DipCatch does not check this price.')).toBeOnTheScreen();

        await press('Rename');
        await userEvent.clear(screen.getByLabelText('Name'));
        await userEvent.type(screen.getByLabelText('Name'), ' Morning beans ');
        await press('Save');
        expect(await screen.findByText('Morning beans')).toBeOnTheScreen();
        expect(sentTo('PATCH', path)).toEqual([{ paused: true }, { title: 'Morning beans' }]);
        expect(readCache(`product/${productId}`)?.data).toMatchObject({ title: 'Morning beans' });

        await press('Remove Shop One');
        expect(await screen.findByText('No shops on this product.')).toBeOnTheScreen();
    });

    it('changes the kept list too, for when the connection is gone right after', async () => {
        writeCache('products', [summary()], anHourAgo);
        serveProduct({ 'GET products': () => answer(500), [`PATCH ${path}`]: { product: detail({ paused: true }) } });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await press('Pause');
        await screen.findByRole('button', { name: 'Resume' });

        expect(readCache('products')).toEqual({ data: [summary({ paused: true })], savedAt: anHourAgo });
    });

    it('says why a change failed', async () => {
        const said = confirmQuestions();
        serveProduct({ [`PATCH ${path}`]: () => refusal(422, 'invalid_input', 'Not now.') });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await press('Pause');

        await waitFor(() => expect(said).toHaveBeenCalledWith('That did not work', 'Not now.'));
        expect(screen.getByRole('button', { name: 'Pause' })).toBeEnabled();
    });

    it('deletes after the question and goes back to the list', async () => {
        const asked = confirmQuestions();
        serveProduct({ [`DELETE ${path}`]: () => answer(204) });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await press('Delete product');

        await waitFor(() => expect(screen).toHavePathname('/'));
        expect(asked).toHaveBeenCalledTimes(1);
        expect(readCache(`product/${productId}`)).toBeUndefined();
    });
});

describe('price alert', () => {
    beforeEach(() => {
        emptyPhone();
        signedIn();
    });

    it('sets a price per unit, typed with a comma', async () => {
        const target = detail({ has_target: true, alert: { ...detail().alert, rules: [{ text: '€4.50 /kg', is_target: true, note: null }] } });
        serveProduct({ [`PUT ${path}/alert`]: { product: target } });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}` });

        await press('Set a price');
        await userEvent.type(await screen.findByLabelText('Price /kg'), '4,50');
        await press('Save');

        expect(await screen.findByText('€4.50 /kg or less')).toBeOnTheScreen();
        expect(sentTo('PUT', `${path}/alert`)).toEqual([{ kind: 'unit', value: '4.50', unit: 'g' }]);
    });

    it('sets a price for the pack of one shop', async () => {
        serveProduct({ [`PUT ${path}/alert`]: { product: detail() } });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}/alert` });

        await userEvent.press(await screen.findByRole('radio', { name: 'Price of the pack' }));
        await userEvent.type(screen.getByLabelText('Price'), '0');
        await press('Save');
        expect(screen.getByText('Enter a price, for example 4.50.')).toBeOnTheScreen();

        await userEvent.clear(screen.getByLabelText('Price'));
        await userEvent.type(screen.getByLabelText('Price'), '9.99');
        await press('Save');

        await waitFor(() => expect(sentTo('PUT', `${path}/alert`)).toEqual([{ kind: 'pack', value: '9.99', shop_id: 'shop-1' }]));
    });

    it('starts over when the product is compared in another unit now', async () => {
        const said = confirmQuestions();
        const perPiece = detail();
        perPiece.alert = { ...perPiece.alert, form: { ...perPiece.alert.form, unit: 'piece', unit_label: '/piece' } };
        let now = detail();
        serveProduct({
            [`GET ${path}`]: () => answer(200, { product: now }),
            [`PUT ${path}/alert`]: () => {
                now = perPiece;

                return refusal(422, 'invalid_input', 'This product is compared in another unit now.');
            },
        });
        await renderRouter('./src/app', { initialUrl: `/product/${productId}/alert` });

        await userEvent.type(await screen.findByLabelText('Price /kg'), '4.50');
        await press('Save');

        expect(await screen.findByLabelText('Price /piece')).toHaveDisplayValue('');
        expect(said).toHaveBeenCalledWith('That did not work', 'This product is compared in another unit now.');
    });

    it('does not turn a price per unit into the price of a pack when the unit is gone', async () => {
        const withoutUnit = detail({ has_target: true });
        withoutUnit.alert.form = { ...withoutUnit.alert.form, kind: 'unit', target: '4.5000', unit: null, unit_label: null };
        serveProduct({}, withoutUnit);
        await renderRouter('./src/app', { initialUrl: `/product/${productId}/alert` });

        expect(await screen.findByLabelText('Price')).toHaveDisplayValue('');
        expect(screen.getByRole('radio', { name: 'Shop One €12.99' })).toBeChecked();
        await press('Save');
        expect(sentTo('PUT', `${path}/alert`)).toEqual([]);
    });

    it('removes the price', async () => {
        const withTarget = detail({ has_target: true });
        withTarget.alert.form = { ...withTarget.alert.form, kind: 'unit', target: '4.5000' };
        serveProduct({ [`DELETE ${path}/alert`]: { product: detail() } }, withTarget);
        await renderRouter('./src/app', { initialUrl: `/product/${productId}/alert` });

        expect(await screen.findByLabelText('Price /kg')).toHaveDisplayValue('4.50');
        await userEvent.press(screen.getByRole('radio', { name: 'Price of the pack' }));
        expect(screen.getByLabelText('Price')).toHaveDisplayValue('');
        await press('Remove this price');

        await waitFor(() => expect(sentTo('DELETE', `${path}/alert`)).toHaveLength(1));
    });
});
