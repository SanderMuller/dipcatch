import type { ListMenuItem, ShoppingMenu } from '@/types/generated';

/*
 * What the list menu says before the server has answered. Inertia applies such
 * a change again on top of each answer that arrives in the meantime, so a menu
 * that shows the change already stays as it is.
 */

export function withListed(menu: ShoppingMenu, id: string): ShoppingMenu {
    if (isOpen(menu, id) || menu.crossedIds.includes(id)) {
        return menu;
    }

    return { ...menu, listedCount: menu.listedCount + 1, openCount: menu.openCount + 1 };
}

export function withoutListed(menu: ShoppingMenu, id: string): ShoppingMenu {
    const crossedOff = menu.crossedIds.includes(id);

    // `items` are the first few open ones only.
    if (! crossedOff && ! isOpen(menu, id) && menu.openCount <= menu.items.length) {
        return menu;
    }

    return {
        listedCount: menu.listedCount - 1,
        openCount: crossedOff ? menu.openCount : menu.openCount - 1,
        crossedIds: menu.crossedIds.filter((crossed) => crossed !== id),
        items: menu.items.filter((item) => item.id !== id),
    };
}

export function withCrossedOff(menu: ShoppingMenu, item: ListMenuItem, crossedOff: boolean): ShoppingMenu {
    if (menu.crossedIds.includes(item.id) === crossedOff) {
        return menu;
    }

    if (crossedOff) {
        return {
            ...menu,
            openCount: menu.openCount - 1,
            crossedIds: [...menu.crossedIds, item.id],
            items: menu.items.filter(({ id }) => id !== item.id),
        };
    }

    return {
        ...menu,
        openCount: menu.openCount + 1,
        crossedIds: menu.crossedIds.filter((id) => id !== item.id),
        items: isOpen(menu, item.id) ? menu.items : [...menu.items, item],
    };
}

function isOpen(menu: ShoppingMenu, id: string): boolean {
    return menu.items.some((item) => item.id === id);
}
