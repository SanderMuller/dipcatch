import { randomUUID } from 'expo-crypto';
import type { ListGroup, ListItem, ShoppingList } from '../../api/types';
import type { ListChange } from '../../db/outbox';

type Product = Pick<ListChange, 'product_id' | 'title' | 'image_url'>;

/** The list as the user made it: the server's list with the waiting changes on top. */
export interface ShownList {
    groups: ListGroup[];
    /** Added on this phone, and not on the server's list yet. */
    waiting: Product[];
    crossedOff: ListItem[];
}

function change(product: Product, action: ListChange['action'], listedAt: string | null): ListChange {
    const { product_id, title, image_url } = product;

    return { id: randomUUID(), product_id, listed_at: listedAt, action, title, image_url, tried: false };
}

export function withAdded(changes: ListChange[], product: Product): ListChange[] {
    const last = changes.filter((kept) => kept.product_id === product.product_id).at(-1);

    if (last?.action === 'add') {
        return changes;
    }

    if (last?.action === 'remove' && last.listed_at === null) {
        // Added, taken back and added again: the first add still does it.
        return changes.filter((kept) => kept !== last);
    }

    return [...changes, change(product, 'add', null)];
}

/** Takes back an add that waits. When the server may have it already, the entry is removed once its `listed_at` is known. */
export function withoutAdded(changes: ListChange[], product: Product): ListChange[] {
    const isAdd = (kept: ListChange): boolean => kept.product_id === product.product_id && kept.action === 'add';
    const others = changes.filter((kept) => !isAdd(kept) || kept.tried);

    return others.some(isAdd) ? [...others, change(product, 'remove', null)] : others;
}

/**
 * The newest change of an entry replaces the one before it, unless that one was
 * sent already. The server applies an id once, so sending it again, in order,
 * keeps a request that arrives late from undoing the newer change.
 */
export function withChange(changes: ListChange[], items: ListItem[], action: 'cross_off' | 'uncross' | 'remove'): ListChange[] {
    const others = changes.filter(
        (kept) => kept.tried || !items.some((item) => item.product_id === kept.product_id && item.listed_at === kept.listed_at),
    );

    return [...others, ...items.map((item) => change(item, action, item.listed_at))];
}

/** A removal without a `listed_at` waits for the answer to the add before it. */
export function sendable(changes: ListChange[]): ListChange[] {
    return changes.filter((kept) => kept.action === 'add' || kept.listed_at !== null);
}

export function withTried(changes: ListChange[], sent: ListChange[]): ListChange[] {
    const ids = idsOf(sent);

    return changes.map((kept) => (ids.has(kept.id) ? { ...kept, tried: true } : kept));
}

/** What still waits after the server answered with `list`, or refused with null. */
export function withoutSent(changes: ListChange[], sent: ListChange[], list: ShoppingList | null): ListChange[] {
    const ids = idsOf(sent);
    const added = new Set(sent.filter((gone) => gone.action === 'add').map((gone) => gone.product_id));
    const items = list?.groups.flatMap((group) => group.items) ?? [];

    return changes
        .filter((kept) => !ids.has(kept.id))
        .flatMap((kept) => {
            if (kept.listed_at !== null || kept.action === 'add' || !added.has(kept.product_id)) {
                return [kept];
            }

            const item = items.find((listed) => listed.product_id === kept.product_id);

            return item === undefined ? [] : [{ ...kept, listed_at: item.listed_at }];
        });
}

function idsOf(changes: ListChange[]): Set<string> {
    return new Set(changes.map((kept) => kept.id));
}

export function shownList(list: ShoppingList | undefined, changes: ListChange[]): ShownList {
    const items = new Map((list?.groups ?? []).flatMap((group) => group.items).map((item) => [item.product_id, item]));
    const waiting = new Map<string, Product>();

    for (const { product_id: id, listed_at: listedAt, action, title, image_url } of changes) {
        const item = items.get(id);

        if (action === 'add') {
            // The server leaves an open product where it is.
            if (item === undefined || item.crossed_off) {
                items.delete(id);
                waiting.set(id, { product_id: id, title, image_url });
            }
        } else if (listedAt === null) {
            items.delete(id);
            waiting.delete(id);
        } else if (item?.listed_at === listedAt) {
            if (action === 'remove') {
                items.delete(id);
            } else {
                items.set(id, { ...item, crossed_off: action === 'cross_off' });
            }
        }
    }

    const groups = (list?.groups ?? [])
        .map((group) => ({ ...group, items: group.items.flatMap((item) => items.get(item.product_id) ?? []).sort(inListOrder) }))
        .filter((group) => group.items.length > 0);

    return { groups, waiting: [...waiting.values()], crossedOff: [...items.values()].filter((item) => item.crossed_off) };
}

/** As the server orders a shop: what is still to buy first, then by the moment it went on the list. */
function inListOrder(a: ListItem, b: ListItem): number {
    return Number(a.crossed_off) - Number(b.crossed_off) || a.listed_at.localeCompare(b.listed_at);
}
