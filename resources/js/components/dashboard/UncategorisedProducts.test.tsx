import { router } from '@inertiajs/react';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage } from '@/test/render';
import type { UncategorisedProduct, UncategorisedProductsData } from '@/types/dashboard';
import { UncategorisedProducts } from './UncategorisedProducts';

const granola: UncategorisedProduct = { id: 'granola', title: 'Granola', image: null, suggested: 'Bakery' };

const thing: UncategorisedProduct = { id: 'thing', title: 'Unsorted thing', image: null, suggested: null };

const data: UncategorisedProductsData = {
    products: [granola, thing],
    hasMore: false,
    canSuggest: true,
    categoryGroups: [{ label: 'Food', options: [{ value: 'food.coffee_tea', label: 'Coffee & tea' }] }],
};

const show = (changes: Partial<UncategorisedProductsData> = {}): ReturnType<typeof renderOnPage> => renderOnPage(<UncategorisedProducts uncategorised={{ ...data, ...changes }} />);

function row(title: string): ReturnType<typeof within> {
    return within(screen.getByRole('link', { name: title }).closest('li') as HTMLElement);
}

test('nothing shows once every product has a category', () => {
    renderOnPage(<UncategorisedProducts uncategorised={null} />);

    expect(screen.queryByTestId('category-suggestions')).toBeNull();
});

test('a suggestion is one click away, and the menu says it is something else', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    show();

    await userEvent.click(row('Granola').getByRole('button', { name: 'Use it: Bakery for Granola' }));

    expect(post.mock.calls[0]?.[0]).toBe('/app/products/granola/category/accept');
    expect(row('Granola').getByTestId('uncategorised-choose').textContent).toBe('Something else for Granola');
    expect(row('Granola').queryByTestId('uncategorised-suggest')).toBeNull();
    expect(row('Unsorted thing').getByTestId('uncategorised-choose').textContent).toBe('Choose a category for Unsorted thing');
    expect(row('Unsorted thing').queryByTestId('uncategorised-use-suggestion')).toBeNull();
});

test('each menu files its own product, and closing it files nothing', async () => {
    const put = vi.spyOn(router, 'put').mockImplementation(() => undefined);
    show();
    expect(screen.queryByTestId('uncategorised-menu')).toBeNull();

    await userEvent.click(row('Unsorted thing').getByTestId('uncategorised-choose'));
    await userEvent.keyboard('{Escape}');
    expect(put).not.toHaveBeenCalled();

    await userEvent.click(row('Unsorted thing').getByTestId('uncategorised-choose'));
    await userEvent.click(screen.getByRole('menuitem', { name: 'Food' }));
    await userEvent.click(screen.getByRole('menuitem', { name: 'Coffee & tea' }));
    expect(put.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/thing/category', { category: 'food.coffee_tea' }]);
});

test('a product can be left without a category', async () => {
    const leave = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Options for Granola' }));
    await userEvent.click(await screen.findByRole('menuitem', { name: 'Leave without a category' }));

    expect(leave.mock.calls[0]?.[0]).toBe('/app/products/granola/category');
});

test('the rest is one link away, when there is more', () => {
    const { unmount } = show();
    expect(screen.queryByTestId('uncategorised-see-all')).toBeNull();
    unmount();

    show({ hasMore: true });
    expect(screen.getByTestId('uncategorised-see-all').getAttribute('href')).toBe('/app/products?category=none');
});

test('asking for a suggestion reads the list again, or says why there is none', async () => {
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    const fetch = answerWith({ message: 'No suggestion right now. Try again in a moment.' });
    show();

    await userEvent.click(row('Unsorted thing').getByTestId('uncategorised-suggest'));
    expect((await screen.findByTestId('uncategorised-suggest-message')).textContent).toBe('No suggestion right now. Try again in a moment.');
    expect(fetch.mock.calls[0]?.[0]).toBe('/app/products/thing/category-suggestion');
    expect(reload).not.toHaveBeenCalled();

    answerWith({ message: null });
    await userEvent.click(row('Unsorted thing').getByTestId('uncategorised-suggest'));
    expect(reload).toHaveBeenCalledWith({ only: ['uncategorised'] });
    expect(screen.queryByTestId('uncategorised-suggest-message')).toBeNull();
});

test('an account that cannot ask has no button for it', () => {
    show({ canSuggest: false });

    expect(screen.queryByTestId('uncategorised-suggest')).toBeNull();
});
