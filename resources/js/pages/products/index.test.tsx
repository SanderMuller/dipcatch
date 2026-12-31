import { router } from '@inertiajs/react';
import { act, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps } from 'react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { productCard } from '@/test/productCard';
import { renderOnPage } from '@/test/render';
import type { ProductFilters, ProductPage } from '@/types/product-list';
import ProductsIndex from './index';

type PageProps = ComponentProps<typeof ProductsIndex>;

const filters: ProductFilters = { search: '', status: 'all', category: '', shop: '', discounted: false, bestBuy: false, onList: false, sort: 'biggest_drop' };

const products: ProductPage = {
    cards: [{ ...productCard('Coffee'), divider: null }],
    emptyMessage: null,
    pagination: { page: 1, lastPage: 1, from: 1, to: 1, total: 1 },
};

const page: PageProps = {
    filters,
    products,
    categoryGroups: [{ value: 'food', label: 'Food & drinks', allLabel: 'All food & drinks', categories: [{ value: 'food.coffee_tea', label: 'Coffee & tea' }] }],
    shops: [{ host: 'ah.nl', name: 'Albert Heijn', favicon: '/ah.png' }],
    offersNoCategory: false,
    offersOnList: false,
    searchSuggestions: [],
    autoCategoriesPromo: null,
    canAddProduct: true,
    productLimitHint: null,
    aiPrompt: null,
};

function show({ filters: chosen = {}, ...changes }: Partial<Omit<PageProps, 'filters'>> & { filters?: Partial<ProductFilters> } = {}, url = '/app/products', shared = {}): ReturnType<typeof renderOnPage> {
    return renderOnPage(<ProductsIndex {...page} {...changes} filters={{ ...filters, ...chosen }} />, shared, url);
}

/** Every address the page asked for. */
function visits(): MockInstance<typeof router.get> {
    return vi.spyOn(router, 'get').mockImplementation(() => undefined);
}

afterEach(() => {
    vi.useRealTimers();
});

test('typing asks once, after a pause, and replaces the address', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const get = visits();
    show();

    await userEvent.setup({ advanceTimers: vi.advanceTimersByTime }).type(screen.getByRole('textbox', { name: 'Search your products' }), 'coffee ');
    expect(get).not.toHaveBeenCalled();

    act(() => {
        vi.advanceTimersByTime(300);
    });
    expect(get).toHaveBeenCalledTimes(1);
    expect(get.mock.calls[0]?.[0]).toBe('/app/products?q=coffee');
    expect(get.mock.calls[0]?.[2]).toMatchObject({ replace: true, preserveState: true, headers: {} });
    // The space may be the start of a next word.
    expect((screen.getByTestId('product-search') as HTMLInputElement).value).toBe('coffee ');
});

test('password managers leave the search field alone', () => {
    show();
    const field = screen.getByPlaceholderText('Search your products');

    expect(field.getAttribute('autocomplete')).toBe('off');
    expect(field.hasAttribute('data-1p-ignore')).toBe(true);
});

test('the sort is a named choice, and only picking one asks to remember it', async () => {
    const get = visits();
    show();
    const sort = screen.getByTestId('product-sort');

    expect([...sort.querySelectorAll('option')].map((option) => option.textContent)).toEqual(['Biggest drop first', 'Newest first', 'Name A-Z', 'Lowest price first']);

    await userEvent.selectOptions(sort, 'Name A-Z');
    expect(get.mock.lastCall?.[0]).toBe('/app/products?sort=title');
    expect(get.mock.lastCall?.[2]).toMatchObject({ headers: { 'X-Remember-Sort': '1' } });

    await userEvent.click(screen.getByTestId('product-discount-filter'));
    expect(get.mock.lastCall?.[2]).toMatchObject({ headers: {} });
});

test('a filter keeps the others and starts at the first page', async () => {
    const get = visits();
    show({ filters: { search: 'coffee', shop: 'ah.nl' } }, '/app/products?q=coffee&shop=ah.nl&page=3');

    await userEvent.click(screen.getByRole('radio', { name: 'Paused' }));

    expect(get.mock.lastCall?.[0]).toBe('/app/products?q=coffee&status=paused&shop=ah.nl');
});

test('best buys can be filtered at a chosen shop only, and go with it', async () => {
    const get = visits();
    const { unmount } = show();
    expect(screen.queryByTestId('product-best-buy-filter')).toBeNull();
    unmount();

    show({ filters: { shop: 'ah.nl', bestBuy: true } });
    expect(screen.getByTestId('product-best-buy-filter')).toBeDefined();

    await userEvent.selectOptions(screen.getByTestId('product-shop-filter'), 'All shops');
    expect(get.mock.lastCall?.[0]).toBe('/app/products');
});

test('the list filter and "No category" show only when they have something to offer', () => {
    const { unmount } = show();
    expect(screen.queryByTestId('product-on-list-filter')).toBeNull();
    expect(screen.queryByTestId('product-category-none')).toBeNull();
    unmount();

    show({ offersOnList: true, offersNoCategory: true });
    expect(screen.getByTestId('product-on-list-filter')).toBeDefined();
    expect(screen.getByTestId('product-category-none')).toBeDefined();
});

test('the category filter offers a whole department and its categories', () => {
    show();
    const options = [...screen.getByTestId('product-category-filter').querySelectorAll('option')];

    expect(options.map((option) => [option.value, option.textContent])).toEqual([
        ['', 'All categories'],
        ['food', 'All food & drinks'],
        ['food.coffee_tea', 'Coffee & tea'],
    ]);
});

test('beside the list, a department opens by itself when the choice is in it', () => {
    show({ filters: { category: 'food.coffee_tea', shop: 'ah.nl' } });
    const categories = within(screen.getByRole('navigation', { name: 'Categories' }));
    const shops = within(screen.getByRole('navigation', { name: 'Shops' }));

    expect(categories.getByRole('button', { name: 'Food & drinks' }).getAttribute('aria-expanded')).toBe('true');
    expect(categories.getByRole('button', { name: 'Coffee & tea' }).getAttribute('aria-current')).toBe('true');
    expect(shops.getByRole('button', { name: 'Albert Heijn' }).getAttribute('aria-current')).toBe('true');
});

test('a suggestion takes the place of the search, and hands the focus back to the field', async () => {
    const get = visits().mockImplementation((_url, _data, options) => {
        options?.onSuccess?.({} as never);
    });
    // As it is in the data: a host never becomes part of a script.
    const host = 'jumbo.com\')+alert(1)+(\'';
    show({
        filters: { search: 'jumbo' },
        searchSuggestions: [{ kind: 'shop', key: host, label: 'Jumbo', favicon: '/jumbo.png' }, { kind: 'category', key: 'food', label: 'Food & drinks', favicon: null }],
    });

    await userEvent.click(screen.getByRole('button', { name: 'Filter by shop Jumbo' }));
    expect(get.mock.lastCall?.[0]).toBe(`/app/products?${new URLSearchParams({ shop: host }).toString()}`);
    expect(document.activeElement).toBe(screen.getByTestId('product-search'));
    expect(screen.getByRole('button', { name: 'Filter by category Food & drinks' })).toBeDefined();
});

test('nothing to suggest shows no row for it', () => {
    show();

    expect(screen.queryByTestId('search-suggestions')).toBeNull();
});

test('a line stands above the first card of a group', () => {
    show({ products: { ...products, cards: [
        { ...productCard('Coffee'), divider: { key: 'at-alert', label: 'At your alert price' } },
        { ...productCard('Tea'), divider: { key: 'drop', label: 'No discount right now' } },
        { ...productCard('Rice'), divider: null },
    ] } });

    expect(screen.getByTestId('at-alert-divider').nextElementSibling?.textContent).toContain('Coffee');
    expect(screen.getByTestId('drop-divider').textContent).toBe('No discount right now');
    expect(screen.getByTestId('drop-divider').nextElementSibling?.textContent).toContain('Tea');
    // Every card of the list can go on the shopping list.
    expect(screen.getAllByTestId('card-list-toggle')).toHaveLength(3);
});

test('an empty list says why', () => {
    show({ products: { cards: [], emptyMessage: 'No product matches that search.', pagination: { page: 1, lastPage: 1, from: null, to: null, total: 0 } } });

    expect(screen.getByText('No product matches that search.')).toBeDefined();
    expect(screen.queryByText(/^Showing/)).toBeNull();
});

test('the pages keep the filters, and the last has no next', () => {
    show({ filters: { status: 'active' }, products: { ...products, pagination: { page: 2, lastPage: 2, from: 25, to: 30, total: 30 } } });
    const pages = within(screen.getByRole('navigation', { name: 'Pagination' }));

    expect(screen.getByText('Showing 25 to 30 of 30 results')).toBeDefined();
    expect(pages.getByRole('link', { name: 'Previous page' }).getAttribute('href')).toBe('/app/products?status=active');
    expect(pages.getByRole('link', { name: 'Page 2' }).getAttribute('aria-current')).toBe('page');
    expect(pages.getByRole('link', { name: 'Page 2' }).getAttribute('href')).toBe('/app/products?status=active&page=2');
    expect(pages.getByRole('link', { name: 'Next page' }).hasAttribute('href')).toBe(false);
});

test('one page of results has no page links', () => {
    show();

    expect(screen.queryByRole('navigation', { name: 'Pagination' })).toBeNull();
});

test.each([[true, 'Try Pro'], [false, 'Get Pro']])('Pro offers to sort the products, with a trial (%s) or without', (offersTrial, label) => {
    show({ autoCategoriesPromo: { offersTrial } });
    const promo = within(screen.getByTestId('auto-categories-promo'));

    expect(promo.getByText('Let Pro sort your products')).toBeDefined();
    expect(promo.getByRole('link').textContent).toBe(label);
    expect(promo.getByRole('link').getAttribute('href')).toBe('/app/pro');
});

test('the product limit is announced, and leads to Pro only while Pro can be bought', () => {
    const hint = 'You follow 19 of the 20 products your plan allows. Pro follows up to 250.';
    const { unmount } = show({ productLimitHint: hint }, '/app/products', { proPitch: { canBuy: false, buttonLabel: 'Try Pro' } });
    expect(screen.getByTestId('product-limit-pro-hint').textContent).toContain(hint);
    expect(screen.queryByRole('link', { name: /Pro/ })).toBeNull();
    unmount();

    show({ productLimitHint: hint }, '/app/products', { proPitch: { canBuy: true, buttonLabel: 'Try Pro' } });
    expect(screen.getByRole('link', { name: /Pro/ }).getAttribute('href')).toBe('/app/pro');
});

test('a filter that fails goes back to what the list shows', async () => {
    visits().mockImplementation((_url, _data, options) => {
        options?.onNetworkError?.(new Error('offline') as never);
    });
    show();

    await userEvent.selectOptions(screen.getByTestId('product-shop-filter'), 'Albert Heijn');

    expect((screen.getByTestId('product-shop-filter') as HTMLSelectElement).value).toBe('');
});
