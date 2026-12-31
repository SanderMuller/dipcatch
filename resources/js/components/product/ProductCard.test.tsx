import { router, usePage } from '@inertiajs/react';
import { act, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { handleFailedVisits } from '@/lib/failures';
import * as flight from '@/lib/flyToList';
import { cardShop, productCard } from '@/test/productCard';
import { answerWith, holdVisits, renderOnLivePage, renderOnPage } from '@/test/render';
import type { ProductPage } from '@/types/product-list';
import { ProductCard } from './ProductCard';

beforeAll(handleFailedVisits);

test('it links to the product, and each shop to its own page in a new tab', () => {
    renderOnPage(<ProductCard product={productCard('Coffee', { shops: [cardShop('ah.nl'), cardShop('jumbo.com')], moreShops: 2 })} />);
    const shop = screen.getByRole('link', { name: /ah\.nl/ });

    expect(screen.getByRole('link', { name: 'Coffee' }).getAttribute('href')).toBe('/app/products/coffee');
    expect([shop.getAttribute('href'), shop.getAttribute('target'), shop.getAttribute('rel')]).toEqual(['https://ah.nl/p/1', '_blank', 'noopener noreferrer']);
    expect(shop.querySelector('img')?.getAttribute('src')).toBe('/ah.nl.png');
    expect(screen.getByRole('link', { name: '+2 more shops' }).getAttribute('href')).toBe('/app/products/coffee');
});

test('it states a drop, the old price, the deal and the lowest pack price', () => {
    renderOnPage(<ProductCard product={productCard('Coffee', {
        price: { text: '€7.99', active: true, was: { text: '€9.99', struck: true, title: 'Was €9.99' }, drop: { percent: 20, measured: 'Measured per pack' } },
        deal: '2 for €4.00 · or €2.85 each',
        lowest: { text: 'Lowest price €1.69 for 200 g at Albert Heijn', deal: 'Bonus until 6 Sep' },
        pack: { text: '€7.99 for 500 g', estimated: false, aside: null, bundle: null },
        regularUnitPrice: '€1.90 /l',
    })} />);

    expect(screen.getByTestId('drop-badge').textContent).toBe('−20%');
    expect(screen.getByTitle('Was €9.99').tagName).toBe('DEL');
    expect(screen.getByTestId('card-deal').textContent).toBe('Deal2 for €4.00 · or €2.85 each');
    expect(screen.getByTestId('lowest-price-note').textContent).toBe('Lowest price €1.69 for 200 g at Albert Heijn · Bonus until 6 Sep');
    expect(screen.getByTitle('Regular price').textContent).toBe('€1.90 /l');
});

test('without a drop it shows no badge and no old price', () => {
    const { container } = renderOnPage(<ProductCard product={productCard('Coffee')} />);

    expect(screen.queryByTestId('drop-badge')).toBeNull();
    expect(container.querySelector('del')).toBeNull();
});

test('a paused product says so, and that its price is the last one read', () => {
    renderOnPage(<ProductCard product={productCard('Soap', { active: false, atTarget: true, price: { text: '€4.79', active: false, was: null, drop: null } })} />);

    expect(screen.getByTestId('paused-label').textContent).toBe('Paused');
    expect(screen.getByText('Last price read')).toBeDefined();
    expect(screen.queryByTestId('at-target-badge')).toBeNull();
    // Pausing lives on the product page, not on the card.
    expect(screen.queryByRole('button')).toBeNull();
});

test('a product at its alert price has the bell, an ordinary one has not', () => {
    const { unmount } = renderOnPage(<ProductCard product={productCard('Coffee', { atTarget: true })} />);
    expect(screen.getByTestId('at-target-badge').textContent).toBe('At or under your target price');
    unmount();

    renderOnPage(<ProductCard product={productCard('Coffee')} />);
    expect(screen.queryByTestId('at-target-badge')).toBeNull();
    expect(screen.queryByTestId('paused-label')).toBeNull();
});

test('without the list button a listed product has a plain label', () => {
    renderOnPage(<ProductCard product={productCard('Coffee', { onList: true })} />);

    expect(screen.queryByTestId('card-list-toggle')).toBeNull();
    expect(within(screen.getByTestId('on-list-label')).getByText('On your shopping list')).toBeDefined();
});

test('the list button adds with a flight to the header, and removes without one', async () => {
    const fly = vi.spyOn(flight, 'flyToList').mockImplementation(() => undefined);
    const add = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    const remove = vi.spyOn(router, 'delete').mockImplementation(() => undefined);

    const { unmount } = renderOnPage(<ProductCard listToggle product={productCard('Coffee')} />);
    await userEvent.click(screen.getByRole('button', { name: 'Add Coffee to shopping list' }));
    expect(add.mock.calls[0]?.[0]).toBe('/app/shopping-list/coffee');
    expect(fly).toHaveBeenCalledTimes(1);
    unmount();

    renderOnPage(<ProductCard listToggle product={productCard('Tea', { onList: true })} />);
    expect(screen.queryByTestId('card-list-tooltip')).toBeNull();
    await userEvent.click(screen.getByRole('button', { name: 'Remove Tea from shopping list' }));
    expect(remove.mock.calls[0]?.[0]).toBe('/app/shopping-list/tea');
    expect(fly).toHaveBeenCalledTimes(1);
});

test('the hover panel is read from the card\'s own address, on hover only', async () => {
    const fetch = answerWith({ title: 'Coffee', image: null, headline: '€2.49', drop: null, deals: [], upcoming: [], shops: [] });
    renderOnPage(<ProductCard product={productCard('Coffee')} />);
    expect(fetch).not.toHaveBeenCalled();

    await userEvent.hover(screen.getByTestId('product-card'));

    expect((await screen.findByTestId('product-card-details')).textContent).toContain('No discount right now.');
    expect(fetch.mock.calls[0]?.[0]).toBe('/app/products/coffee/card-details');
});

test('a product is on the list at once, and off it again when that fails', async () => {
    const sent = holdVisits();
    const Shown = (): ReactElement => {
        const { products, shoppingMenu } = usePage<{ products: ProductPage }>().props;

        return <>{products.cards.map((card) => <ProductCard key={card.id} listToggle product={card} />)}<output>{shoppingMenu?.openCount}</output></>;
    };
    await renderOnLivePage(<Shown />, {
        products: { cards: [productCard('Coffee'), productCard('Tea')].map((card) => ({ ...card, divider: null })), emptyMessage: null, pagination: {} },
        shoppingMenu: { listedCount: 0, openCount: 0, crossedIds: [], items: [] },
    }, '/app/products');

    await userEvent.click(screen.getByRole('button', { name: 'Add Coffee to shopping list' }));
    expect(await screen.findByRole('button', { name: 'Remove Coffee from shopping list' })).toBeDefined();
    expect(screen.getByRole('button', { name: 'Add Tea to shopping list' })).toBeDefined();
    expect(screen.getByRole('status').textContent).toBe('1');

    act(() => {
        sent.find(({ method }) => method === 'post')!.fail(500);
    });
    expect(await screen.findByRole('button', { name: 'Add Coffee to shopping list' })).toBeDefined();
    expect(screen.getByRole('status').textContent).toBe('0');
});
