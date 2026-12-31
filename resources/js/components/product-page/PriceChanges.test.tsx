import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { historyWith } from '@/test/productPage';
import { answerWith, pageWith, renderOnPage } from '@/test/render';
import type { PriceChange } from '@/types/product-page';
import { PriceChanges } from './PriceChanges';

const change = (over: Partial<PriceChange> = {}): PriceChange => ({
    at: '2026-12-20T12:00:00+00:00', when: '20 Dec, 13:00', from: '€10.00', to: '€5.00', percent: -50, shop: 'beanstore.example',
    action: { text: 'Price alert.', icon: 'bell', caught: false }, ...over,
});

test('loads nothing until it is opened', async () => {
    const fetch = answerWith({ rows: [change()], hasMore: false });
    renderOnPage(<PriceChanges productId="p1" history={historyWith({ range: '30' })} access="list" />);
    const toggle = screen.getByRole('button', { name: 'Show price changes' });

    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(fetch).not.toHaveBeenCalled();

    fireEvent.click(toggle);
    const row = (await screen.findByText('beanstore.example')).closest('li');

    expect(row?.textContent).toMatch(/€10\.00.*to.*€5\.00.*-50%.*20 Dec, 13:00.*Price alert\./);
    expect(fetch.mock.calls[0]?.[0]).toBe('/app/products/p1/price-changes?range=30&limit=10');
    expect(screen.getByRole('button', { name: 'Hide price changes' })).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Show more' })).toBeNull();
});

test('asks for ten more at a time', async () => {
    const fetch = answerWith({ rows: [change()], hasMore: true });
    renderOnPage(<PriceChanges productId="p1" history={historyWith()} access="list" />);
    fireEvent.click(screen.getByRole('button', { name: 'Show price changes' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Show more' }));

    await waitFor(() => {
        expect(fetch.mock.calls.at(-1)?.[0]).toContain('limit=20');
    });
});

test('a period without changes says so', async () => {
    answerWith({ rows: [], hasMore: false });
    renderOnPage(<PriceChanges productId="p1" history={historyWith()} access="list" />);
    fireEvent.click(screen.getByRole('button', { name: 'Show price changes' }));

    expect(await screen.findByText('No price changes in this period.')).toBeDefined();
});

test('a failed load says so and can be tried again', async () => {
    answerWith({}, 500);
    renderOnPage(<PriceChanges productId="p1" history={historyWith()} access="list" />);
    fireEvent.click(screen.getByRole('button', { name: 'Show price changes' }));
    const again = await screen.findByRole('button', { name: 'Try again' });

    answerWith({ rows: [change()], hasMore: false });
    fireEvent.click(again);

    expect(await screen.findByText('beanstore.example')).toBeDefined();
});

test('offers Pro instead of the list, and asks the server for nothing', () => {
    const fetch = answerWith({});
    renderOnPage(<PriceChanges productId="p1" history={historyWith()} access="offer" />, { proPitch: { canBuy: true, offersTrial: false, buttonLabel: 'Get Pro' } });
    fireEvent.click(screen.getByRole('button', { name: 'Show price changes' }));

    expect(screen.getByTestId('price-changes-pro')).toBeDefined();
    expect(fetch).not.toHaveBeenCalled();
});

test('an open list loads again when the history changes, as after a shop was removed', async () => {
    const fetch = answerWith({ rows: [change()], hasMore: false });
    const { result, Page } = pageWith(historyWith(), (history) => <PriceChanges productId="p1" history={history} access="list" />);
    renderOnPage(<Page />);
    fireEvent.click(screen.getByRole('button', { name: 'Show price changes' }));
    await screen.findByText('beanstore.example');

    answerWith({ rows: [], hasMore: false });
    act(() => {
        result.answer(historyWith());
    });

    expect(await screen.findByText('No price changes in this period.')).toBeDefined();
    expect(fetch).toHaveBeenCalledOnce();
});
