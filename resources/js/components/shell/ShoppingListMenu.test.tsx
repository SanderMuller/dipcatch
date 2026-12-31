import { router, usePage } from '@inertiajs/react';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { handleFailedVisits } from '@/lib/failures';
import { holdVisits, pageWith, renderOnLivePage, renderOnPage } from '@/test/render';
import type { ListMenuItem, ShoppingMenu } from '@/types/generated';
import { ShoppingListMenu } from './ShoppingListMenu';

const item = (id: string, listedAt: number): ListMenuItem => ({ id, title: `Product ${id}`, image: null, detail: '€1.00 · Jumbo', listedAt });
const empty: ShoppingMenu = { listedCount: 0, openCount: 0, crossedIds: [], items: [] };

async function openMenu(menu: ShoppingMenu): Promise<ReturnType<typeof renderOnPage>> {
    const view = renderOnPage(<ShoppingListMenu menu={menu} />);
    await userEvent.click(screen.getByRole('button', { name: /^Shopping list/ }));
    await screen.findByTestId('shopping-list-open');

    return view;
}

beforeAll(handleFailedVisits);

test('it tells an empty list from one where everything is crossed off', async () => {
    const { unmount } = await openMenu(empty);
    expect(screen.getByText('Nothing on your list yet.')).toBeDefined();
    expect(screen.queryByTestId('shopping-list-badge')).toBeNull();
    unmount();

    await openMenu({ ...empty, listedCount: 1, crossedIds: ['a'] });
    expect(screen.getByText('Everything is crossed off.')).toBeDefined();
});

test('it says 9+ above nine items, and how many more the menu leaves out', async () => {
    await openMenu({ listedCount: 10, openCount: 10, crossedIds: [], items: [item('a', 1), item('b', 2)] });

    expect(screen.getByTestId('shopping-list-badge').textContent).toBe('9+');
    expect(screen.getByText('and 8 more')).toBeDefined();
});

test('an item crossed off here stays in its place, to undo', async () => {
    const patch = vi.spyOn(router, 'patch').mockReturnValue(undefined);
    const open: ShoppingMenu = { listedCount: 2, openCount: 2, crossedIds: [], items: [item('a', 1), item('b', 2)] };
    const { result, Page } = pageWith(open, (menu) => <ShoppingListMenu menu={menu} />);
    renderOnPage(<Page />);
    await userEvent.click(screen.getByRole('button', { name: /^Shopping list/ }));
    await userEvent.click(await screen.findByLabelText('Cross off Product a'));

    expect(patch).toHaveBeenCalledWith('/app/shopping-list/a', { crossed_off: true }, expect.anything());

    act(() => {
        result.answer({ ...open, openCount: 1, crossedIds: ['a'], items: [item('b', 2)] });
    });

    const rows = screen.getAllByTestId('shopping-menu-item');
    expect(rows).toHaveLength(2);
    expect(within(rows[0]!).getByLabelText('Put Product a back on the list')).toBeDefined();
});

test('two items crossed off at once both stay, although the first answer is still on its way', async () => {
    const patch = vi.spyOn(router, 'patch').mockReturnValue(undefined);
    const open: ShoppingMenu = { listedCount: 2, openCount: 2, crossedIds: [], items: [item('a', 1), item('b', 2)] };
    const { result, Page } = pageWith(open, (menu) => <ShoppingListMenu menu={menu} />);
    renderOnPage(<Page />);
    await userEvent.click(screen.getByRole('button', { name: /^Shopping list/ }));
    await userEvent.click(await screen.findByLabelText('Cross off Product a'));
    await userEvent.click(screen.getByLabelText('Cross off Product b'));

    // Not async, the second would cancel the first before it reached the server.
    expect(patch.mock.calls.map(([, , options]) => options?.async)).toEqual([true, true]);

    act(() => {
        result.answer({ ...open, openCount: 0, crossedIds: ['a', 'b'], items: [] });
    });

    expect(screen.getAllByTestId('shopping-menu-item')).toHaveLength(2);
});

test('crossing off and removing show at once, and are undone when they fail', async () => {
    const sent = holdVisits();
    const Shown = (): ReactElement => <ShoppingListMenu menu={usePage().props.shoppingMenu!} />;
    await renderOnLivePage(<Shown />, { shoppingMenu: { listedCount: 2, openCount: 2, crossedIds: [], items: [item('a', 1), item('b', 2)] } });
    await userEvent.click(screen.getByRole('button', { name: 'Shopping list, 2 to buy' }));

    await userEvent.click(await screen.findByLabelText('Cross off Product a'));
    expect(await screen.findByLabelText('Put Product a back on the list')).toBeDefined();
    expect(screen.getByTestId('shopping-list-badge').textContent).toBe('1');

    await userEvent.click(screen.getByLabelText('Remove Product b from shopping list'));
    await waitFor(() => {
        expect(screen.getAllByTestId('shopping-menu-item')).toHaveLength(1);
    });
    expect(screen.queryByTestId('shopping-list-badge')).toBeNull();
    expect(sent.map(({ method }) => method)).toEqual(['patch', 'delete']);

    act(() => {
        sent.forEach((visit) => {
            visit.fail(500);
        });
    });
    expect(await screen.findByLabelText('Cross off Product a')).toBeDefined();
    expect(await screen.findByLabelText('Cross off Product b')).toBeDefined();
    expect(screen.getByTestId('shopping-list-badge').textContent).toBe('2');
});
