import { createStore } from '../store';
import { open } from './database';

/** A change to the shopping list that the server has not confirmed yet. */
export interface ListChange {
    id: string;
    product_id: string;
    /** Which entry of the list the user saw. Null for a product that is not on the server's list yet. */
    listed_at: string | null;
    action: 'add' | 'cross_off' | 'uncross' | 'remove';
    /** To show a product that only this phone has on the list. */
    title: string;
    image_url: string | null;
    /** Sent at least once, so the server may know it already. */
    tried: boolean;
}

function read(): ListChange[] {
    return open()
        .getAllSync<{ json: string }>('SELECT json FROM outbox ORDER BY rowid')
        .map((row) => JSON.parse(row.json) as ListChange);
}

const waiting = createStore<ListChange[]>(read());

export const waitingChanges = waiting.get;
export const useWaitingChanges = waiting.use;

export function changeOutbox(edit: (changes: ListChange[]) => ListChange[]): void {
    const database = open();
    let edited: ListChange[] = [];

    database.withTransactionSync(() => {
        edited = edit(read());
        database.runSync('DELETE FROM outbox');

        for (const change of edited) {
            database.runSync('INSERT INTO outbox (id, json) VALUES (?, ?)', change.id, JSON.stringify(change));
        }
    });

    waiting.set(edited);
}

export function wipeOutbox(): void {
    changeOutbox(() => []);
}
