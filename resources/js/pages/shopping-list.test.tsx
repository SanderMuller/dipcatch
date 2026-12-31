import { router, usePage } from '@inertiajs/react';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { handleFailedVisits } from '@/lib/failures';
import { holdVisits, renderOnLivePage, renderOnPage } from '@/test/render';
import ShoppingList from './shopping-list';
import type { ShoppingListData } from './shopping-list';

const ah = { host: 'ah.nl', name: 'Albert Heijn', favicon: '/ah.png' };

const lidl = { host: 'lidl.nl', name: 'Lidl', favicon: '/lidl.png' };

const coffee = { id: 'coffee', title: 'Coffee', image: null, crossedOff: false, price: '€3.49', soldAt: null, pack: '€6.98 /kg', deal: '2 for €6.00' };

const list: ShoppingListData = {
    openCount: 1,
    crossedOffCount: 1,
    shopCount: 1,
    shops: [{ ...ah, going: true, toBuy: 1 }, { ...lidl, going: false, toBuy: 0 }],
    groups: [{ shop: ah, skipped: false, open: 1, items: [coffee, { ...coffee, id: 'milk', title: 'Milk', crossedOff: true, pack: null, deal: null }] }],
};

const show = (changes: Partial<ShoppingListData> = {}, skip: string[] = []): ReturnType<typeof renderOnPage> => renderOnPage(<ShoppingList list={{ ...list, ...changes }} skip={skip} today="Wednesday 30 December 2026" />, {}, '/app/shopping-list');

beforeAll(handleFailedVisits);

test('an empty list says so and offers nothing to print', () => {
    show({ openCount: 0, crossedOffCount: 0, shopCount: 0, shops: [], groups: [] });

    expect(within(screen.getByTestId('shopping-list-empty')).getByText('Your shopping list is empty.')).toBeDefined();
    expect(screen.queryByTestId('shopping-list-print')).toBeNull();
    expect(screen.queryByTestId('shopping-list-shops')).toBeNull();
});

test('an item says what its box does', () => {
    show();

    expect((screen.getByRole('checkbox', { name: 'Cross off Coffee' }) as HTMLInputElement).checked).toBe(false);
    expect((screen.getByRole('checkbox', { name: 'Put Milk back on the list' }) as HTMLInputElement).checked).toBe(true);
    expect(screen.getAllByTestId('shopping-list-item')[0]?.textContent).toBe('Coffee€6.98 /kg2 for €6.00€3.49');
    expect(screen.getByTestId('shopping-list-open-count').textContent).toBe('Wednesday 30 December 2026 · 1 to buy');
});

test('crossing off sends the state it asks for, so two tabs cannot undo each other', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    show();

    await userEvent.click(screen.getByRole('checkbox', { name: 'Cross off Coffee' }));
    await userEvent.click(screen.getByRole('checkbox', { name: 'Put Milk back on the list' }));

    expect(patch.mock.calls.map((call) => call.slice(0, 2))).toEqual([
        ['/app/shopping-list/coffee', { crossed_off: true }],
        ['/app/shopping-list/milk', { crossed_off: false }],
    ]);
});

test('removing an item leaves the focus on the page', async () => {
    const send = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Remove Coffee from shopping list' }));

    expect(send.mock.calls[0]?.[0]).toBe('/app/shopping-list/coffee');
    expect(document.activeElement?.id).toBe('shopping-list-heading');
});

test('a shop button takes the shop out of the trip and back, in the address', async () => {
    const visit = vi.spyOn(router, 'get').mockImplementation(() => undefined);
    show({}, ['lidl.nl']);
    const [going, skipped] = screen.getAllByTestId('shopping-list-shop-toggle');

    expect([going?.getAttribute('aria-pressed'), skipped?.getAttribute('aria-pressed')]).toEqual(['true', 'false']);
    expect(within(going as HTMLElement).getByTitle('1 to buy here')).toBeDefined();

    await userEvent.click(going as HTMLElement);
    expect(visit.mock.lastCall?.[0]).toBe('/app/shopping-list?skip%5B%5D=lidl.nl&skip%5B%5D=ah.nl');

    // The first choice is still on its way, and counts.
    await userEvent.click(skipped as HTMLElement);
    expect(visit.mock.lastCall?.[0]).toBe('/app/shopping-list?skip%5B%5D=ah.nl');
});

test('a product that only a skipped shop sells offers to go there', async () => {
    const visit = vi.spyOn(router, 'get').mockImplementation(() => undefined);
    show({ groups: [{ shop: null, skipped: true, open: 1, items: [{ ...coffee, soldAt: lidl }] }] }, ['lidl.nl']);

    expect(screen.getByRole('heading', { level: 2 }).textContent).toBe('Only at shops you skipNot on this trip');
    expect(screen.getByText('Sold at Lidl')).toBeDefined();

    await userEvent.click(screen.getByRole('button', { name: 'Go to Lidl too' }));
    expect(visit.mock.lastCall?.[0]).toBe('/app/shopping-list');
});

test('a product no shop sells now has no price', () => {
    show({ groups: [{ shop: null, skipped: false, open: 1, items: [{ ...coffee, price: null, pack: null, deal: null }] }] });

    expect(screen.getByText('No shop sells this now')).toBeDefined();
    expect(screen.getByTestId('shopping-list-price').textContent).toBe('');
});

test('clearing asks first, then closes and moves the focus to the heading', async () => {
    const send = vi.spyOn(router, 'delete').mockImplementation((_, options) => {
        options?.onSuccess?.({} as never);
        options?.onFinish?.({} as never);
    });
    show();

    await userEvent.click(screen.getByTestId('shopping-list-clear'));
    expect((await screen.findByRole('dialog')).textContent).toContain('Remove 1 crossed-off item from the list?');
    expect(send).not.toHaveBeenCalled();

    await userEvent.click(screen.getByTestId('shopping-list-clear-confirm'));
    expect(send.mock.calls[0]?.[0]).toBe('/app/shopping-list/crossed-off');
    await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
    });
    await waitFor(() => {
        expect(document.activeElement?.id).toBe('shopping-list-heading');
    });
});

test('nothing crossed off, nothing to clear', () => {
    show({ crossedOffCount: 0 });

    expect(screen.queryByTestId('shopping-list-clear')).toBeNull();
});

test('a slow change to an item brings no list with it, and loads one after the shop choice', async () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    const visit = vi.spyOn(router, 'get').mockImplementation(() => undefined);
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    show();
    await userEvent.click(screen.getByRole('checkbox', { name: 'Cross off Coffee' }));
    // The answer would put the list and the address of before the choice back.
    expect(patch.mock.calls[0]?.[2]).toMatchObject({ preserveUrl: true, only: ['shoppingMenu'] });

    await userEvent.click(screen.getAllByTestId('shopping-list-shop-toggle')[0] as HTMLElement);
    patch.mock.calls[0]?.[2]?.onFinish?.({} as never);
    expect(reload).not.toHaveBeenCalled();

    visit.mock.calls[0]?.[2]?.onFinish?.({} as never);
    expect(reload.mock.calls[0]?.[0]).toMatchObject({ only: ['list', 'shoppingMenu'] });
});

test('a removed item is gone at once, and back when that fails', async () => {
    const sent = holdVisits();
    const Shown = (): ReactElement => <ShoppingList list={usePage<{ list: ShoppingListData }>().props.list} skip={[]} today="" />;
    await renderOnLivePage(<Shown />, { list }, '/app/shopping-list');

    await userEvent.click(screen.getByRole('button', { name: 'Remove Coffee from shopping list' }));
    await waitFor(() => {
        expect(screen.getAllByTestId('shopping-list-item')).toHaveLength(1);
    });
    expect(screen.getByTestId('shopping-list-open-count').textContent).toContain('0 to buy');

    // The last item of a shop takes the shop with it.
    await userEvent.click(screen.getByRole('button', { name: 'Remove Milk from shopping list' }));
    expect(await screen.findByTestId('shopping-list-empty')).toBeDefined();

    act(() => {
        sent.forEach((visit) => {
            visit.fail(500);
        });
    });
    await waitFor(() => {
        expect(screen.getAllByTestId('shopping-list-item')).toHaveLength(2);
    });
    expect(screen.getByTestId('shopping-list-open-count').textContent).toContain('1 to buy');
    // What the server has, in case an answer in between was taken for the old state.
    expect(sent.at(-1)).toMatchObject({ method: 'get', headers: { 'X-Inertia-Partial-Data': 'list,shoppingMenu' } });
});
