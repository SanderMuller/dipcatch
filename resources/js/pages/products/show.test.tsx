import { router } from '@inertiajs/react';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { suggestionsWith } from '@/test/addShop';
import { pageWith, productWith, shopRow, shopsWith } from '@/test/productPage';
import type { ProductPageProps } from '@/types/product-page';
import ProductShow from './show';

vi.mock('@inertiajs/react', async (original) => ({ ...await original<object>(), usePage: () => ({ props: {}, url: '/app/products/p1' }) }));

const page = (change: Partial<ProductPageProps> = {}): ReactElement => <ProductShow {...pageWith({ shopSuggestions: suggestionsWith(), ...change })} />;

beforeEach(() => {
    Element.prototype.scrollIntoView = vi.fn();
    vi.stubGlobal('confirm', vi.fn(() => true));
});

const openMenu = async (shop: string, item: string): Promise<void> => {
    fireEvent.click(screen.getByRole('button', { name: `Actions for ${shop}` }));
    fireEvent.click(await screen.findByRole('menuitem', { name: item }));
};

test('the add-shop form opens with the room left on the plan, and stays open when the page refreshes', () => {
    const { rerender } = render(page());
    expect(screen.queryByText('2 of 4 shops on your plan')).toBeNull();

    fireEvent.click(screen.getByTestId('add-shop-toggle'));
    fireEvent.change(screen.getByRole('textbox', { name: /shop|link/i }), { target: { value: 'https://beans.example/p/2' } });
    expect(screen.getByText('2 of 4 shops on your plan')).toBeDefined();

    rerender(page({ product: productWith({ title: 'Renamed' }), shops: shopsWith([shopRow('Beanstore')]) }));
    expect(screen.getByTestId('add-shop-toggle').getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByDisplayValue('https://beans.example/p/2')).toBeDefined();
});

test('a plan without a limit shows no count', () => {
    render(page({ shops: shopsWith([], { limit: null }), addShop: { open: true, start: null } }));

    expect(screen.getByTestId('add-shop-toggle').textContent).toBe('Cancel');
    expect(screen.queryByText(/shops on your plan/)).toBeNull();
});

test('at the limit the button makes way for the reason', () => {
    render(page({ product: productWith({ shopCount: 5 }), shops: shopsWith([shopRow('Beanstore')], { canAdd: false }), shopSuggestions: null }));

    expect(screen.queryByTestId('add-shop-toggle')).toBeNull();
    expect(screen.getByText(/Your plan compares up to 4 shops per product, and this one has 5\./)).toBeDefined();
    expect(screen.getByText(/All of them keep being checked/)).toBeDefined();
    expect(screen.getByRole('link', { name: /Compare plans/ })).toBeDefined();
});

test('the form that the last shop closed stays closed once there is room again', () => {
    const { rerender } = render(page());
    fireEvent.click(screen.getByTestId('add-shop-toggle'));

    rerender(page({ shops: shopsWith([shopRow('Beanstore')], { canAdd: false }) }));
    rerender(page());

    expect(screen.getByTestId('add-shop-toggle').getAttribute('aria-expanded')).toBe('false');
});

test('the article number warning can be hidden', () => {
    const hide = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    render(page({ shops: shopsWith([shopRow('Beanstore')], { gtinWarning: 'These shops report different article numbers.' }) }));
    fireEvent.click(within(screen.getByTestId('gtin-warning')).getByRole('button', { name: 'Hide warning' }));

    expect(hide.mock.calls[0]?.[0]).toBe('/app/products/p1/gtin-warning');
});

test('editing a shop opens at its link, saves each field on its own, and closing gives focus back to its menu', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    render(page({ shops: shopsWith([shopRow('Beanstore', { notes: 'Old note', ownSize: { amount: '', unit: 'g' } })]) }));
    await openMenu('Beanstore', 'Edit shop');
    const panel = within(await screen.findByTestId('edit-shop'));

    expect(document.activeElement).toBe(panel.getByLabelText('Product link'));
    expect(panel.getByDisplayValue('Old note')).toBeDefined();
    expect(panel.getByTestId('edit-pack-size')).toBeDefined();
    fireEvent.click(panel.getByRole('button', { name: 'Save notes' }));
    expect(patch.mock.calls.map((call) => call.slice(0, 2))).toEqual([['/app/products/p1/shops/beanstore/notes', { notes: 'Old note' }]]);

    fireEvent.click(panel.getByRole('button', { name: 'Close' }));
    expect(screen.queryByTestId('edit-shop')).toBeNull();
    expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Actions for Beanstore' }));
});

test('"Add the size" opens the panel at the size', () => {
    render(page({ shops: shopsWith([shopRow('Beanstore', { asksPackSize: true, packSize: null, ownSize: { amount: '', unit: 'piece' } })]) }));
    fireEvent.click(screen.getByTestId('ask-pack-size'));

    expect(document.activeElement).toBe(screen.getByTestId('edit-pack-size-amount'));
    expect(screen.getByTestId<HTMLSelectElement>('edit-pack-size-unit').value).toBe('piece');
});

test('a new link that drops the size empties the open field, and leaves the focus alone', () => {
    const withSize = (url: string, amount: string): ReactElement => page({ shops: shopsWith([shopRow('Beanstore', { url, asksPackSize: true, packSize: null, ownSize: { amount, unit: 'g' } })]) });
    const { rerender } = render(withSize('https://beanstore.example/p/1', '500'));
    fireEvent.click(screen.getByTestId('ask-pack-size'));
    const link = screen.getByLabelText('Product link');
    link.focus();

    rerender(withSize('https://beanstore.example/p/2', ''));

    expect(screen.getByTestId<HTMLInputElement>('edit-pack-size-amount').value).toBe('');
    expect(document.activeElement).toBe(link);
});

test('a save in the shop panel says what happened, or what is wrong with it', async () => {
    vi.spyOn(router, 'patch').mockImplementation((url, _data, options) => {
        if (url.toString().endsWith('/pack-size')) {
            void options?.onError?.({ amount: 'Enter a number.' });
        } else {
            options?.onFlash?.({ message: 'Saved. The price is €4.50.' });
        }
    });
    render(page({ shops: shopsWith([shopRow('Beanstore', { ownSize: { amount: 'x', unit: 'g' } })]) }));
    await openMenu('Beanstore', 'Edit shop');

    fireEvent.click(await screen.findByRole('button', { name: 'Save the link and check again' }));
    expect(await screen.findByText('Saved. The price is €4.50.')).toBeDefined();

    fireEvent.click(screen.getByTestId('edit-pack-size-save'));
    expect(await screen.findByText('Enter a number.')).toBeDefined();
    expect(screen.getByTestId('edit-pack-size-amount').getAttribute('aria-invalid')).toBe('true');
});

test('a shop whose page states its size has no size to fill in', async () => {
    render(page());
    await openMenu('Beanstore', 'Edit shop');

    expect(await screen.findByTestId('edit-shop')).toBeDefined();
    expect(screen.queryByTestId('edit-pack-size')).toBeNull();
});

test('removing a shop asks first, then looks for other suggestions', async () => {
    const remove = vi.spyOn(router, 'delete').mockImplementation((_url, options) => {
        void options?.onSuccess?.({} as never);
    });
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    render(page());

    vi.mocked(window.confirm).mockReturnValueOnce(false);
    await openMenu('Beanstore', 'Remove');
    expect(remove).not.toHaveBeenCalled();

    await openMenu('Beanstore', 'Remove');
    expect(remove.mock.calls[0]?.[0]).toBe('/app/products/p1/shops/beanstore');
    expect(reload).toHaveBeenCalledWith({ only: ['shopSuggestions', 'packSizePrompt'] });
    await waitFor(() => {
        expect(document.activeElement).toBe(screen.getByRole('heading', { name: 'Shop comparison' }));
    });
});

test('the list button names the next step', () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    const remove = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    const { rerender } = render(page());
    fireEvent.click(screen.getByRole('button', { name: 'Add to shopping list' }));
    rerender(page({ product: productWith({ onList: true }) }));
    fireEvent.click(screen.getByRole('button', { name: 'Remove from shopping list' }));

    expect(post.mock.calls[0]?.[0]).toBe('/app/shopping-list/p1');
    expect(remove.mock.calls[0]?.[0]).toBe('/app/shopping-list/p1');
});

test('asks for the category every two seconds while it is being found', () => {
    const poll = { start: vi.fn(), stop: vi.fn(), destroy: vi.fn() };
    const start = vi.spyOn(router, 'poll').mockReturnValue(poll);
    const { rerender } = render(page());
    expect(poll.start).not.toHaveBeenCalled();

    rerender(page({ product: productWith({ categorising: true }) }));
    expect(start.mock.calls[0]?.slice(0, 2)).toMatchObject([2000, { only: ['product'] }]);
    expect(poll.start).toHaveBeenCalledOnce();

    poll.stop.mockClear();
    rerender(page());
    expect(poll.stop).toHaveBeenCalled();
    expect(poll.start).toHaveBeenCalledOnce();
});

test('takes a suggested shop out of the address, so a reload does not check it again', () => {
    // The form checks the suggested page as soon as it opens.
    vi.stubGlobal('fetch', vi.fn(async () => new Promise(() => undefined)));
    window.history.replaceState({}, '', '/app/products/p1?suggest=https%3A%2F%2Fbeans.example%2Fp%2F2&finding=3&range=30');
    const replace = vi.spyOn(router, 'replace').mockImplementation(() => undefined);
    render(page({ addShop: { open: true, start: { url: 'https://beans.example/p/2' } } }));

    expect(replace.mock.calls[0]?.[0]).toMatchObject({ url: '/app/products/p1?range=30' });
});
