import { focusManager } from '@tanstack/react-query';
import { useEffect } from 'react';
import { Alert } from 'react-native';
import { api, whenServerAnswers } from '../../api/client';
import { ApiError } from '../../api/errors';
import { queryClient } from '../../api/queryClient';
import type { ShoppingList } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { reportCrash } from '../../crash';
import { writeCache } from '../../db/cache';
import { changeOutbox, useWaitingChanges, waitingChanges, type ListChange } from '../../db/outbox';
import { t } from '../../i18n';
import { sendable, withoutSent, withTried } from './changes';

/** The most that the server takes in one request. */
const MOST = 200;

const RETRY_MS = 30_000;

const queryKey = ['shopping-list'];

let sending: Promise<void> | null = null;

/** The server asked this session for fewer requests. */
let pause = { session: 0, until: 0 };

/** Sends what waits, one request at a time. Ends when nothing is left, or at the first failure. */
export function sendWaitingChanges(): Promise<void> {
    sending ??= sendAll().finally(() => {
        sending = null;
    });

    return sending;
}

async function sendAll(): Promise<void> {
    let goOn = true;

    while (goOn && !(pause.session === sessionNumber() && Date.now() < pause.until)) {
        const batch = sendable(waitingChanges()).slice(0, MOST);
        goOn = batch.length > 0 && (await send(batch));
    }
}

/** False when the rest has to wait for a later try. */
async function send(batch: ListChange[]): Promise<boolean> {
    const session = sessionNumber();
    changeOutbox((changes) => withTried(changes, batch));
    let list: ShoppingList;

    try {
        list = await api.changeShoppingList(batch);
    } catch (error) {
        return session === sessionNumber() && drop(batch, error);
    }

    if (session !== sessionNumber()) {
        return false;
    }

    // An older list on its way must not replace this one.
    await queryClient.cancelQueries({ queryKey });

    if (session !== sessionNumber()) {
        return false;
    }

    writeCache('shopping-list', list);
    queryClient.setQueryData(queryKey, list);
    changeOutbox((changes) => withoutSent(changes, batch, list));

    return true;
}

/** Gives up on changes that the server refuses. False when the failure can pass, so they stay. */
function drop(batch: ListChange[], error: unknown): boolean {
    if (!isRefusal(error)) {
        wait(error);

        return false;
    }

    changeOutbox((changes) => withoutSent(changes, batch, null));
    reportCrash(error);
    void queryClient.invalidateQueries({ queryKey });
    Alert.alert(t('tab.shoppingList'), t('list.notSaved'));

    return true;
}

/**
 * DipCatch itself says no, and will say no again. A 4xx in another shape comes
 * from something in between, such as the sign-in page of a public network.
 */
function isRefusal(error: unknown): error is ApiError {
    return (
        error instanceof ApiError &&
        error.code !== 'server_error' &&
        error.status >= 400 &&
        error.status < 500 &&
        ![401, 426, 429].includes(error.status)
    );
}

function wait(error: unknown): void {
    if (error instanceof ApiError && error.status === 429) {
        pause = { session: sessionNumber(), until: Date.now() + (error.retryAfter ?? RETRY_MS / 1000) * 1000 };
    }
}

/** Keeps the outbox moving while somebody is signed in. */
export function useListSync(): void {
    const isWaiting = useWaitingChanges().length > 0;

    useEffect(() => {
        void sendWaitingChanges();

        const stopAnswers = whenServerAnswers(() => void sendWaitingChanges());
        const stopFocus = focusManager.subscribe((isInFront) => {
            if (isInFront) {
                void sendWaitingChanges();
            }
        });

        return () => {
            stopAnswers();
            stopFocus();
        };
    }, []);

    useEffect(() => {
        if (!isWaiting) {
            return;
        }

        const timer = setInterval(() => {
            if (focusManager.isFocused()) {
                void sendWaitingChanges();
            }
        }, RETRY_MS);

        return () => clearInterval(timer);
    }, [isWaiting]);
}
