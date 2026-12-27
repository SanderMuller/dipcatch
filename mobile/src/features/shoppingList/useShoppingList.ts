import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';
import type { ListItem } from '../../api/types';
import { changeOutbox, useWaitingChanges, type ListChange } from '../../db/outbox';
import { shownList, withAdded, withChange, withoutAdded } from './changes';
import { sendWaitingChanges } from './sync';

const listQuery = keptQuery('shopping-list', api.shoppingList);

export function useShoppingList() {
    const query = useQuery(listQuery);
    const changes = useWaitingChanges();
    const shown = useMemo(() => shownList(query.data, changes), [query.data, changes]);

    return { query, shown };
}

type Product = Parameters<typeof withAdded>[1];

/** Every change shows at once and goes to the server when it can. */
function edit(change: (changes: ListChange[]) => ListChange[]): void {
    changeOutbox(change);
    void sendWaitingChanges();
}

export const addToList = (product: Product): void => edit((changes) => withAdded(changes, product));

export const takeBack = (product: Product): void => edit((changes) => withoutAdded(changes, product));

export const crossOff = (item: ListItem, crossedOff: boolean): void =>
    edit((changes) => withChange(changes, [item], crossedOff ? 'cross_off' : 'uncross'));

export const removeFromList = (items: ListItem[]): void => edit((changes) => withChange(changes, items, 'remove'));
