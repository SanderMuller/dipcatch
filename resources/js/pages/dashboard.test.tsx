import { screen, within } from '@testing-library/react';
import { productCard } from '@/test/productCard';
import { renderOnPage } from '@/test/render';
import type { DashboardOverview, ShoppingTrip } from '@/types/dashboard';
import Dashboard from './dashboard';

const coffee = { id: 'coffee', title: 'Coffee', image: null };

const recent = { ...coffee, active: true, addedAgo: '2 days ago', shopCount: 2 };

const trip: ShoppingTrip = { shop: { host: 'ah.nl', name: 'Albert Heijn', favicon: '/ah.png' }, hasStore: true, count: 4, atAlert: 2, onOffer: 1, products: [coffee] };

const empty: DashboardOverview = { trips: [], atAlert: [], drops: [], recent: [], addSecondShopTo: null, worthALook: [] };

const ideas = { hidden: false, total: 2, handled: 0, groups: [], skipped: [] };

function show(overview: Partial<DashboardOverview> = {}): void {
    renderOnPage(<Dashboard canAddProduct overview={{ ...empty, ...overview }} trackingIdeas={ideas} uncategorised={null} />);
}

/** The section headings, in the order a person meets them. */
const headings = (): Array<string | null> => screen.getAllByRole('heading', { level: 2 }).map((heading) => heading.textContent);

test('a new account is invited to track its first product, and offered nothing else yet', () => {
    show();

    expect(screen.getByText('Track your first product')).toBeDefined();
    expect(screen.queryByTestId('recently-added')).toBeNull();
    expect(screen.queryByTestId('suggested-shops')).toBeNull();
    expect(screen.queryByText('Add a second shop to compare')).toBeNull();
});

test('the invitation goes once something is tracked', () => {
    show({ recent: [recent, { ...recent, id: 'pasta', title: 'Pasta', active: false, shopCount: 1 }] });

    expect(screen.queryByText('Track your first product')).toBeNull();
    expect(screen.getByText('Added 2 days ago · 2 shops')).toBeDefined();
    expect(screen.getByText('Added 2 days ago · 1 shop · Paused')).toBeDefined();
});

test('the products at their alert price come before the drops', () => {
    show({ atAlert: [productCard('Under my alert')], drops: [{ ...productCard('Only dropped'), droppedAgo: '3 hours ago' }], recent: [recent] });

    expect(headings().slice(0, 3)).toEqual(['At your alert price', 'Biggest drops', 'Recently added']);
    expect(screen.getByText('Dropped 3 hours ago')).toBeDefined();
    expect(screen.getByRole('link', { name: 'All drops' }).getAttribute('href')).toBe('/app/products?discounted=true');
});

test('with every drop at its alert price there is no empty drops section', () => {
    show({ atAlert: [productCard('Under my alert')], recent: [recent] });

    expect(screen.queryByTestId('biggest-drops')).toBeNull();
});

test('without a drop or an alert it says that nothing dropped', () => {
    show({ recent: [recent] });

    expect(screen.queryByTestId('at-alert')).toBeNull();
    expect(within(screen.getByTestId('biggest-drops')).getByText(/^No active drops right now\./)).toBeDefined();
    expect(screen.queryByRole('link', { name: 'All drops' })).toBeNull();
});

test('its cards say what is on the shopping list, with no button to change it', () => {
    show({ atAlert: [productCard('Coffee', { onList: true })], recent: [recent] });

    expect(screen.getByTestId('on-list-label')).toBeDefined();
    expect(screen.queryByTestId('card-list-toggle')).toBeNull();
});

test('shops with a store come before online-only ones, whatever their size', () => {
    show({ trips: [{ ...trip, shop: { host: 'bol.com', name: 'bol.com', favicon: '/bol.png' }, hasStore: false, count: 9 }, trip], recent: [recent] });
    const text = screen.getByTestId('shopping-trips').textContent;
    const order = ['Shops with a store', 'Albert Heijn', 'Online only', 'bol.com'].map((part) => text.indexOf(part));

    expect(order).toEqual([...order].sort((a, b) => a - b));
    expect(order).not.toContain(-1);
});

test('a trip links to the products it counts', () => {
    show({ trips: [trip], recent: [recent] });
    const row = within(screen.getByTestId('shopping-trip'));

    expect(row.getByText('4 best buys')).toBeDefined();
    expect(row.getByText('and 3 more')).toBeDefined();
    expect(row.getAllByRole('link').map((link) => [link.textContent.trim(), link.getAttribute('href')])).toEqual([
        ['Albert Heijn', '/app/products?shop=ah.nl&bestBuy=true'],
        ['Coffee', '/app/products/coffee'],
        ['2 at alert price', '/app/products?shop=ah.nl&bestBuy=true&discounted=true'],
        ['1 on offer', '/app/products?shop=ah.nl&bestBuy=true&discounted=true'],
        ['Everything at Albert Heijn', '/app/products?shop=ah.nl'],
    ]);
});

test('a trip leaves out a count of nothing', () => {
    show({ trips: [{ ...trip, atAlert: 0, onOffer: 0, count: 1 }], recent: [recent] });

    expect(screen.getByText('1 best buy')).toBeDefined();
    expect(screen.queryByTestId('trip-at-alert')).toBeNull();
    expect(screen.queryByTestId('trip-on-offer')).toBeNull();
});

test('a product at one shop only gets a way to add a second', () => {
    show({ recent: [recent], worthALook: [
        { key: 'a', kind: 'ending', product: coffee, note: 'Deal at Albert Heijn ends in 2 days' },
        { key: 'b', kind: 'single', product: { ...coffee, id: 'tea', title: 'Tea' }, note: 'Tracked at one shop only.' },
    ] });
    const rows = within(screen.getByTestId('worth-a-look'));

    expect(rows.getByText('Deal at Albert Heijn ends in 2 days')).toBeDefined();
    expect(rows.getAllByRole('link', { name: 'Add a shop' }).map((link) => link.getAttribute('href'))).toEqual(['/app/products/tea?add-shop=1']);
});

test('the nudge for a second shop opens the product with the form open', () => {
    show({ recent: [recent], addSecondShopTo: 'coffee' });

    expect(screen.getByText('Add a second shop to compare')).toBeDefined();
    expect(screen.getByTestId('add-second-shop').getAttribute('href')).toBe('/app/products/coffee?add-shop=1');
});

test('while the suggested shops load, their place is held above Worth a look', () => {
    show({ recent: [recent], worthALook: [{ key: 'a', kind: 'failing', product: coffee, note: 'DipCatch cannot read Jumbo right now.' }] });

    expect(screen.getByText('Looking for other shops that sell your products…')).toBeDefined();
    expect(headings().slice(-2)).toEqual(['Add suggested shops to your products', 'Worth a look']);
});
