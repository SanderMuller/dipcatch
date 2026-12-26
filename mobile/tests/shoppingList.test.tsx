import { captureException } from '@sentry/react-native';
import { focusManager } from '@tanstack/react-query';
import { act, screen, userEvent, waitFor } from '@testing-library/react-native';
import { openDatabaseSync } from 'expo-sqlite';
import { router } from 'expo-router';
import { renderRouter } from 'expo-router/testing-library';
import { Alert } from 'react-native';
import { queryClient } from '../src/api/queryClient';
import type { ListItem, ShoppingList } from '../src/api/types';
import { readCache, writeCache } from '../src/db/cache';
import { prepare } from '../src/db/database';
import { changeOutbox, waitingChanges, type ListChange } from '../src/db/outbox';
import { sendable, shownList, withAdded, withChange, withoutAdded, withTried } from '../src/features/shoppingList/changes';
import { sendWaitingChanges } from '../src/features/shoppingList/sync';
import { answer, detail, emptyPhone, fetcher, history, listItem, productId, refusal, sentTo, serve, signedIn } from './phone';

type Sent = Pick<ListChange, 'id' | 'product_id' | 'listed_at' | 'action'>;

const teaId = '0197f1a2-0000-7000-8000-000000000002';
const coffee = listItem();
const tea = listItem({ product_id: teaId, title: 'Example tea', listed_at: '2026-12-20T11:00:00Z' });

/** The list on the server, with the rules of `ApplyListChanges`. */
class Server {
    known = new Set<string>();
    batches: Sent[][] = [];
    /** Set to answer something else than the list. */
    reply: ((apply: () => Response) => Response | Promise<Response>) | null = null;

    constructor(public items: ListItem[]) {}

    list(): ShoppingList {
        const crossed = this.items.filter((item) => item.crossed_off);
        const items = [...this.items.filter((item) => !item.crossed_off), ...crossed];

        return {
            open_count: items.length - crossed.length,
            crossed_off_count: crossed.length,
            groups: items.length === 0 ? [] : [{ shop: { name: 'Shop One', host: 'one.example' }, items }],
        };
    }

    apply(changes: Sent[]): string[] {
        return changes.filter((change) => !this.known.has(change.id) && !this.applyOne(change)).map((change) => change.id);
    }

    private applyOne({ id, product_id, listed_at, action }: Sent): boolean {
        const item = this.items.find((listed) => listed.product_id === product_id);

        if (action === 'add') {
            if (item === undefined || item.crossed_off) {
                this.items = this.items.filter((listed) => listed !== item);
                this.items.push(listItem({ product_id, title: 'From the server', listed_at: '2026-12-27T09:00:00Z' }));
            }
        } else if (item === undefined || item.listed_at !== listed_at) {
            return false;
        } else if (action === 'remove') {
            this.items = this.items.filter((listed) => listed !== item);
        } else {
            this.items = this.items.map((listed) => (listed === item ? { ...item, crossed_off: action === 'cross_off' } : listed));
        }

        this.known.add(id);

        return true;
    }

    replies() {
        return {
            [`GET products/${productId}`]: { product: detail() },
            [`GET products/${productId}/history`]: { history: history([]) },
            'GET shopping-list': () => answer(200, this.list()),
            'POST shopping-list/changes': (init: RequestInit) => {
                const { changes } = JSON.parse(String(init.body)) as { changes: Sent[] };
                this.batches.push(changes);
                const apply = (): Response => {
                    const skipped = this.apply(changes);

                    return answer(200, { ...this.list(), skipped });
                };

                return this.reply === null ? apply() : this.reply(apply);
            },
        };
    }

    actions(): string[][] {
        return this.batches.map((batch) => batch.map((change) => change.action));
    }
}

let server: Server;

const connect = (): void => serve(server.replies());
const disconnect = (): void => void fetcher.mockReset().mockRejectedValue(new TypeError('Network request failed'));
const box = (title: string) => screen.getByRole('checkbox', { name: `Cross off ${title}` });
const press = async (name: string): Promise<void> => userEvent.press(await screen.findByRole('button', { name }));
const settle = async (ms = 0): Promise<void> => act(async () => void (await jest.advanceTimersByTimeAsync(ms)));
const isWaiting = () => waitingChanges().map(({ action, listed_at }) => [action, listed_at]);

async function openList(initialUrl = '/shopping-list'): Promise<void> {
    await renderRouter('./src/app', { initialUrl });
    await screen.findByText(initialUrl === '/shopping-list' ? /^Example coffee beans$/ : 'Price history');
}

beforeEach(() => {
    emptyPhone();
    signedIn({ expiresAt: Date.now() + 24 * 60 * 60 * 1000 });
    server = new Server([coffee, tea]);
    connect();
});

describe('shopping list', () => {
    it('shows what to buy for each shop, and opens a product', async () => {
        const nowhere = listItem({ product_id: 'x', title: 'Example lamp', price_text: null, price_note: null });
        serve({
            ...server.replies(),
            'GET shopping-list': { ...server.list(), groups: [...server.list().groups, { shop: null, items: [nowhere] }] },
        });
        await openList();

        expect(screen.getByText('Shop One')).toBeOnTheScreen();
        expect(screen.getByText('2 to buy')).toBeOnTheScreen();
        expect(screen.getByText('No shop sells this now')).toBeOnTheScreen();

        await userEvent.press(screen.getByText('Example coffee beans'));
        expect(screen).toHavePathname(`/product/${productId}`);
    });

    it('crosses off, puts back and removes', async () => {
        await openList();

        await userEvent.press(box('Example coffee beans'));
        await waitFor(() => expect(waitingChanges()).toEqual([]));
        expect(box('Example coffee beans')).toBeChecked();
        expect(screen.getByText('1 to buy')).toBeOnTheScreen();
        expect(screen.getAllByRole('checkbox')[1]).toHaveAccessibleName('Cross off Example coffee beans');

        await userEvent.press(box('Example coffee beans'));
        await waitFor(() => expect(waitingChanges()).toEqual([]));
        expect(box('Example coffee beans')).not.toBeChecked();

        await press('Remove Example coffee beans from the list');
        await press('Remove Example tea from the list');
        expect(await screen.findByText('Your shopping list is empty')).toBeOnTheScreen();
        expect(server.actions()).toEqual([['cross_off'], ['uncross'], ['remove'], ['remove']]);

        await press('To your products');
        expect(screen).toHavePathname('/');
    });

    it('clears every product that the user saw crossed off', async () => {
        const ask = jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.at(-1)?.onPress?.());
        server.items = [coffee, { ...tea, crossed_off: true }];
        await openList();

        await press('Clear crossed off (1)');

        expect(ask).toHaveBeenCalledWith('Clear crossed off (1)', 'The products stay tracked. Only the list forgets them.', expect.anything());
        await waitFor(() => expect(server.items).toEqual([coffee]));
        expect(screen.queryByText('Example tea')).toBeNull();
    });

    it('adds and removes from the product screen', async () => {
        server.items = [];
        await openList(`/product/${productId}`);

        await press('Add to shopping list');
        await waitFor(() => expect(server.items).toHaveLength(1));

        await press('Remove from shopping list');
        await waitFor(() => expect(server.items).toEqual([]));
        expect(await screen.findByRole('button', { name: 'Add to shopping list' })).toBeOnTheScreen();
    });

    it('does not offer to add a product that is on a list the phone does not know', async () => {
        writeCache(`product/${productId}`, detail({ on_shopping_list: true }));
        disconnect();
        await openList(`/product/${productId}`);

        expect(screen.queryByRole('button', { name: 'Add to shopping list' })).toBeNull();
    });
});

describe('without a connection', () => {
    it('shows a tap at once, keeps it, and sends it later', async () => {
        writeCache('shopping-list', server.list());
        disconnect();
        await openList();

        await userEvent.press(box('Example coffee beans'));
        await press('Remove Example tea from the list');
        await settle();

        expect(box('Example coffee beans')).toBeChecked();
        expect(screen.queryByText('Example tea')).toBeNull();
        expect(isWaiting()).toEqual([
            ['cross_off', coffee.listed_at],
            ['remove', tea.listed_at],
        ]);

        // The app is closed and opened again.
        await screen.unmount();
        queryClient.clear();
        connect();
        await openList();

        await waitFor(() => expect(waitingChanges()).toEqual([]));
        expect(server.items).toEqual([{ ...coffee, crossed_off: true }]);
        expect(readCache('shopping-list')?.data).toEqual(server.list());
    });

    it('does not let a request that arrives late undo a newer tap', async () => {
        await openList();
        server.reply = () => {
            throw new TypeError('Network request failed');
        };
        await userEvent.press(box('Example coffee beans'));
        await waitFor(() => expect(waitingChanges()[0]?.tried).toBe(true));
        const [late] = server.batches;

        server.reply = null;
        await userEvent.press(box('Example coffee beans'));
        await waitFor(() => expect(waitingChanges()).toEqual([]));
        server.apply(late!);

        expect(server.items[0]).toMatchObject({ crossed_off: false });
        expect(box('Example coffee beans')).not.toBeChecked();
    });

    it('shows an added product as waiting, and takes it back when the server had it already', async () => {
        server.items = [];
        writeCache('shopping-list', server.list());
        // The server applies the change, but its answer gets lost.
        server.reply = (apply) => {
            apply();
            throw new TypeError('Network request failed');
        };
        await openList(`/product/${productId}`);
        await press('Add to shopping list');
        await waitFor(() => expect(server.items).toHaveLength(1));
        await screen.unmount();

        disconnect();
        await openList();
        const heading = screen.getByText('Waiting for a connection');
        expect(heading).toBeOnTheScreen();
        await userEvent.press(box('Example coffee beans'));
        expect(screen.queryByText('Example coffee beans')).toBeNull();

        server.reply = null;
        connect();
        await act(sendWaitingChanges);
        expect(server.items).toEqual([]);
        expect(waitingChanges()).toEqual([]);
        expect(screen.getByText('Your shopping list is empty')).toBeOnTheScreen();
    });

    it('sends again every 30 seconds, when the app comes to the front, and after any other answer', async () => {
        await openList();
        disconnect();
        await userEvent.press(box('Example coffee beans'));

        connect();
        await settle(29_000);
        const before = server.batches.length;
        await settle(1_000);
        expect(server.batches.length).toBe(before + 1);
        expect(waitingChanges()).toEqual([]);
        await settle(60_000);
        expect(server.batches.length).toBe(before + 1);

        disconnect();
        await userEvent.press(box('Example coffee beans'));
        connect();
        await act(async () => {
            focusManager.setFocused(false);
            focusManager.setFocused(true);
        });
        await settle();
        expect(waitingChanges()).toEqual([]);
        focusManager.setFocused(undefined);

        disconnect();
        await userEvent.press(box('Example coffee beans'));
        connect();
        await act(async () => void queryClient.refetchQueries({ queryKey: ['me'] }));
        await settle();
        expect(waitingChanges()).toEqual([]);
    });
});

describe('answers of the server', () => {
    it('sends one request at a time and keeps what the user did in the meantime', async () => {
        await openList();
        let arrive = (): void => {};
        server.reply = (apply) => new Promise((resolve) => (arrive = () => resolve(apply())));

        await userEvent.press(box('Example coffee beans'));
        await userEvent.press(box('Example coffee beans'));
        await userEvent.press(box('Example coffee beans'));
        await userEvent.press(box('Example coffee beans'));
        await userEvent.press(box('Example tea'));
        expect(server.actions()).toEqual([['cross_off']]);

        server.reply = null;
        await act(async () => arrive());
        await settle();

        expect(server.actions()).toEqual([['cross_off'], ['uncross', 'cross_off']]);
        expect(box('Example coffee beans')).not.toBeChecked();
        expect(box('Example tea')).toBeChecked();
        expect(waitingChanges()).toEqual([]);
    });

    it('does not let an older list replace the answer to a change', async () => {
        await openList();
        const old = answer(200, server.list());
        let arrive = (): void => {};
        serve({ ...server.replies(), 'GET shopping-list': () => new Promise<Response>((resolve) => (arrive = () => resolve(old))) });
        await act(async () => void queryClient.refetchQueries({ queryKey: ['shopping-list'] }));

        await press('Remove Example tea from the list');
        await waitFor(() => expect(waitingChanges()).toEqual([]));
        await act(async () => arrive());
        await settle();

        expect(screen.queryByText('Example tea')).toBeNull();
        expect(readCache('shopping-list')?.data).toEqual(server.list());
    });

    it('shows the list of the server when it skipped a change', async () => {
        await openList();
        const again = { ...coffee, listed_at: '2026-12-26T10:00:00Z' };
        server.items = [again];

        await userEvent.press(box('Example coffee beans'));
        await waitFor(() => expect(waitingChanges()).toEqual([]));

        expect(box('Example coffee beans')).not.toBeChecked();
        expect(readCache('shopping-list')?.data).toEqual(server.list());
    });

    it('drops changes that DipCatch refuses, and says so', async () => {
        const said = jest.spyOn(Alert, 'alert').mockImplementation();
        await openList();
        server.reply = () => refusal(422, 'invalid_input');

        await userEvent.press(box('Example coffee beans'));

        await waitFor(() => expect(said).toHaveBeenCalledWith('Shopping list', 'Some changes to your list were not saved.'));
        expect(waitingChanges()).toEqual([]);
        expect(captureException).toHaveBeenCalledTimes(1);
        await settle();
        expect(box('Example coffee beans')).not.toBeChecked();
    });

    it.each([
        ['a server problem', () => answer(500)],
        ['an update that the app needs', () => refusal(426, 'app_outdated')],
        ['the page of a public network', () => answer(403)],
    ])('keeps the changes after %s', async (_name, reply) => {
        const said = jest.spyOn(Alert, 'alert').mockImplementation();
        said.mockClear();
        await openList();
        server.reply = reply;

        await userEvent.press(box('Example coffee beans'));
        await settle();

        expect(isWaiting()).toEqual([['cross_off', coffee.listed_at]]);
        expect(said).not.toHaveBeenCalled();
    });

    it('waits as long as the server asks', async () => {
        await openList();
        server.reply = () => answer(429, { error: { code: 'too_many_requests', message: 'Slow down.' } }, { 'Retry-After': '50' });
        await userEvent.press(box('Example coffee beans'));
        await settle();
        server.reply = null;

        await settle(45_000);
        expect(server.batches).toHaveLength(1);
        await settle(20_000);
        expect(server.batches).toHaveLength(2);
        expect(waitingChanges()).toEqual([]);

        server.reply = () => answer(429, undefined, { 'Retry-After': '50' });
        await userEvent.press(box('Example coffee beans'));
        await settle();
        server.reply = null;
        await act(async () => signedIn());
        changeOutbox((changes) => withChange(changes, [coffee], 'cross_off'));
        await act(sendWaitingChanges);
        expect(waitingChanges()).toEqual([]);
    });

    it('sends at most 200 changes in a request', async () => {
        server.items = Array.from({ length: 201 }, (_, index) => listItem({ product_id: `p${index}` }));
        changeOutbox((changes) => withChange(changes, server.items, 'remove'));

        await act(sendWaitingChanges);

        expect(server.batches.map((batch) => batch.length)).toEqual([200, 1]);
        expect(server.items).toEqual([]);
    });
});

describe('signing out', () => {
    const question = '1 change on your shopping list is not saved yet. Sign out anyway?';

    it('sends what waits first', async () => {
        const ask = jest.spyOn(Alert, 'alert').mockImplementation((_title, _text, buttons) => buttons?.at(-1)?.onPress?.());
        await openList('/shopping-list');
        disconnect();
        await userEvent.press(box('Example coffee beans'));
        serve({ ...server.replies(), 'DELETE token': () => answer(204) });
        await act(async () => router.navigate('/account'));

        await press('Sign out');

        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(ask).not.toHaveBeenCalledWith('Sign out', question, expect.anything(), expect.anything());
        expect(server.items[0]).toMatchObject({ crossed_off: true });
        expect(sentTo('DELETE', 'token')).toHaveLength(1);
    });

    it('asks when it cannot send, and loses the changes only after a yes', async () => {
        let answerNo = true;
        jest.spyOn(Alert, 'alert').mockImplementation((_title, text, buttons) =>
            buttons?.at(text === question && answerNo ? 0 : -1)?.onPress?.(),
        );
        // Two taps on one product are one change to the user.
        changeOutbox((changes) => withChange(changes, [coffee], 'cross_off'));
        changeOutbox((changes) => withChange(withTried(changes, changes), [coffee], 'uncross'));
        disconnect();
        await renderRouter('./src/app', { initialUrl: '/account' });

        await press('Sign out');
        await waitFor(() => expect(Alert.alert).toHaveBeenCalledWith('Sign out', question, expect.anything(), expect.anything()));
        expect(screen.getByRole('button', { name: 'Sign out' })).toBeEnabled();
        expect(waitingChanges()).toHaveLength(2);

        answerNo = false;
        await press('Sign out');
        expect(await screen.findByRole('button', { name: 'Sign in or create an account' })).toBeOnTheScreen();
        expect(waitingChanges()).toEqual([]);
    });
});

describe('the outbox', () => {
    const product = { product_id: productId, title: 'Example coffee beans', image_url: null };
    const tried = (changes: ListChange[]): ListChange[] => changes.map((change) => ({ ...change, tried: true }));

    it('forgets an add that was never sent when it is taken back', () => {
        expect(withoutAdded(withAdded([], product), product)).toEqual([]);
    });

    it('keeps one add when a product is added, taken back and added again', () => {
        const added = tried(withAdded([], product));
        const takenBack = withoutAdded(added, product);

        expect(sendable(takenBack)).toEqual(added);
        expect(shownList(undefined, takenBack).waiting).toEqual([]);
        expect(withAdded(takenBack, product)).toEqual(added);
    });

    it('adds again after the entry of the first add was removed', () => {
        const added = tried(withAdded([], product));
        const removed = withChange(added, [coffee], 'remove');

        expect(withAdded(removed, product).map((change) => change.action)).toEqual(['add', 'remove', 'add']);
        expect(withoutAdded(withAdded(removed, product), product).map((change) => change.action)).toEqual(['add', 'remove', 'remove']);
    });

    it('stays when a new version of the app drops the kept answers', () => {
        const database = openDatabaseSync('any');
        prepare(database);
        database.runSync("INSERT INTO outbox (id, json) VALUES ('1', '{}')");
        database.runSync("INSERT INTO cache (key, json, saved_at) VALUES ('me', '{}', 1)");
        database.execSync('PRAGMA user_version = 0');

        prepare(database);

        expect(database.getAllSync('SELECT id FROM outbox')).toHaveLength(1);
        expect(database.getAllSync('SELECT key FROM cache')).toEqual([]);
    });
});
