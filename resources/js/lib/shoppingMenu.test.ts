import type { ListMenuItem, ShoppingMenu } from '@/types/generated';
import { withCrossedOff, withListed, withoutListed } from './shoppingMenu';

const item = (id: string): ListMenuItem => ({ id, title: id, image: null, detail: '', listedAt: 1 });

/** Two to buy, of which the menu shows both, and one crossed off. */
const menu: ShoppingMenu = { listedCount: 3, openCount: 2, crossedIds: ['c'], items: [item('a'), item('b')] };

test('an added product counts, and its row comes with the answer', () => {
    expect(withListed(menu, 'new')).toEqual({ ...menu, listedCount: 4, openCount: 3 });
});

test('a removed product counts as one less to buy only while it was not crossed off', () => {
    expect(withoutListed(menu, 'a')).toEqual({ ...menu, listedCount: 2, openCount: 1, items: [item('b')] });
    expect(withoutListed(menu, 'c')).toEqual({ ...menu, listedCount: 2, crossedIds: [] });
});

test('a product the menu has no room to show can be removed', () => {
    expect(withoutListed({ ...menu, listedCount: 4, openCount: 3 }, 'd')).toEqual(menu);
});

test('crossing off and putting back undo each other', () => {
    const crossedOff = withCrossedOff(menu, item('b'), true);

    expect(crossedOff).toEqual({ ...menu, openCount: 1, crossedIds: ['c', 'b'], items: [item('a')] });
    expect(withCrossedOff(crossedOff, item('b'), false)).toEqual(menu);
});

test.each<[string, ShoppingMenu]>([
    ['added', withListed(menu, 'a')],
    ['removed', withoutListed(menu, 'gone')],
    ['crossed off', withCrossedOff(menu, item('c'), true)],
    ['put back', withCrossedOff(menu, item('a'), false)],
])('a menu that has a product %s already stays as it is', (_case, changed) => {
    expect(changed).toEqual(menu);
});
