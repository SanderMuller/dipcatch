import { router } from '@inertiajs/react';
import { fireEvent, screen, within } from '@testing-library/react';
import { vi } from 'vitest';
import { historyWith, lineWith } from '@/test/productPage';
import { renderOnPage } from '@/test/render';
import { PriceHistoryCard } from './PriceHistoryCard';

const pitch = { canBuy: true, offersTrial: false, buttonLabel: 'Get Pro' };

const perUnit = historyWith({
    perUnit: 'per kilo',
    basis: 'unit',
    rows: [
        { date: '2026-12-01T12:00:00Z', price: 5, unit: 20, shop: 'small.example', unitShop: 'big.example' },
        { date: '2026-12-20T12:00:00Z', price: 5, unit: 20, now: 5, nowUnit: 20, shop: 'small.example', unitShop: 'big.example' },
    ],
    lines: { price: lineWith(), unit: lineWith({ ticks: [0, 10, 20], now: { text: '€20.00 per kilo', dropToday: null } }) },
});

test('labels where the line ends, with today\'s fall', () => {
    const { unmount } = renderOnPage(<PriceHistoryCard productId="p1" history={historyWith()} />);
    expect(screen.getByTestId('now-callout-price').textContent).toBe('Now€5.00');
    expect(screen.queryByTestId('notified-callout-price')).toBeNull();
    unmount();

    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith({ lines: { price: lineWith({ now: { text: '€5.00', dropToday: 15 } }), unit: null } })} />);
    expect(screen.getByTestId('now-callout-price').textContent).toBe('Now · ↓ 15% lower today€5.00');
});

test('marks the last alert with the price it stated, and names the dots', () => {
    const rows = historyWith().rows.map((row, index) => index === 1 ? { ...row, notified: 5 } : row);
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith({ rows, hasNotified: true, lines: { price: lineWith({ notified: '€5.00' }), unit: null } })} />);

    expect(screen.getByTestId('notified-callout-price').textContent).toBe('Notified€5.00');
    expect(within(screen.getByTestId('price-history-chart-price')).getByText('Lowest price')).toBeDefined();
});

test('a tapped point stays when the finger lifts, and goes with the pointer of a mouse', () => {
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith()} />);
    const chart = screen.getByRole('group', { name: /Price chart/ });

    fireEvent.pointerDown(chart, { pointerType: 'touch', clientX: 1 });
    fireEvent.pointerLeave(chart, { pointerType: 'touch' });
    expect(screen.getByTestId('price-history-tooltip')).toBeDefined();
    fireEvent.pointerLeave(chart, { pointerType: 'mouse' });
    expect(screen.queryByTestId('price-history-tooltip')).toBeNull();
});

test('the arrow keys read each point, and Escape closes the reading', () => {
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith()} />);
    const chart = screen.getByRole('group', { name: /Price chart/ });

    fireEvent.keyDown(chart, { key: 'End' });
    expect(screen.getByTestId('price-history-tooltip').textContent).toContain('roaster.example');
    fireEvent.keyDown(chart, { key: 'Home' });
    expect(screen.getByTestId('price-history-tooltip').textContent).toContain('beanstore.exampleLowest price€10.00');
    fireEvent.keyDown(chart, { key: 'Escape' });
    expect(screen.queryByTestId('price-history-tooltip')).toBeNull();
});

test('the readings are in a table and a summary too, and a gap says so', () => {
    const rows = [...historyWith().rows, { date: '2026-12-25T12:00:00Z', price: null }];
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith({ rows })} />);
    const table = screen.getByRole('table', { name: 'Price history' });

    expect(within(table).getAllByRole('cell').map((cell) => cell.textContent)).toEqual([
        'Shop: beanstore.example, Lowest price: €10.00',
        'Shop: roaster.example, Lowest price: €5.00',
        'Shop: roaster.example, Lowest price: €5.00',
        'No price',
    ]);
    expect(screen.getByText('Now €5.00. Between €5.00 and €10.00 in this period.')).toBeDefined();
});

test('a product compared per kilo opens on that line and can show the pack price', () => {
    renderOnPage(<PriceHistoryCard productId="p1" history={perUnit} />);

    expect(screen.getByTestId('now-callout-unit').textContent).toBe('Now€20.00 per kilo');
    expect(screen.getByText('Price per kilo, at the shop that is the best value.')).toBeDefined();

    fireEvent.click(screen.getByRole('radio', { name: 'Lowest price' }));
    expect(screen.getByTestId('now-callout-price')).toBeDefined();
    expect(screen.queryByTestId('now-callout-unit')).toBeNull();
    expect(screen.getByText('Price per pack, at the shop with the lowest price.')).toBeDefined();
});

test('a product without a per-unit line has no line to choose', () => {
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith()} />);

    expect(screen.queryByTestId('price-history-basis')).toBeNull();
});

test('the range goes into the address, and the standard one leaves it', () => {
    const get = vi.spyOn(router, 'get').mockImplementation(() => undefined);
    const { unmount } = renderOnPage(<PriceHistoryCard productId="p1" history={historyWith()} />, {}, '/app/products/p1');
    fireEvent.click(screen.getByRole('radio', { name: 'Last 30 days' }));
    unmount();

    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith({ range: '30' })} />, {}, '/app/products/p1?range=30');
    fireEvent.click(screen.getByRole('radio', { name: 'Last 90 days' }));

    expect(get.mock.calls.map(([url]) => url)).toEqual(['/app/products/p1?range=30', '/app/products/p1']);
    expect(get.mock.calls[0]?.[2]).toMatchObject({ only: ['history'], preserveScroll: true, replace: true });
});

test('says why the long ranges are missing, with a way to Pro only while it is sold', () => {
    const history = historyWith({ notice: 'Your plan shows the last 90 days.' });
    const { unmount } = renderOnPage(<PriceHistoryCard productId="p1" history={history} />, { proPitch: pitch });
    expect(within(screen.getByTestId('history-pro-hint')).getByRole('link').getAttribute('href')).toBe('/app/pro');
    unmount();

    renderOnPage(<PriceHistoryCard productId="p1" history={history} />, { proPitch: { ...pitch, canBuy: false } });
    expect(within(screen.getByTestId('history-pro-hint')).queryByRole('link')).toBeNull();
});

test('a new product has no chart yet', () => {
    renderOnPage(<PriceHistoryCard productId="p1" history={historyWith({ rows: [] })} />);

    expect(screen.getByText('No price history yet.')).toBeDefined();
    expect(screen.queryByTestId('price-history-chart-price')).toBeNull();
});
