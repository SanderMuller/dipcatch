import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';
import { Alert } from 'react-native';
import { api } from '../../api/client';
import { ApiError, errorText } from '../../api/errors';
import { queryClient } from '../../api/queryClient';
import { sessionNumber } from '../../auth/session';
import { t } from '../../i18n';
import { createStore } from '../../store';
import { currentAccount, keepBilling } from '../account/useAccount';
import { refreshProducts } from '../products/useProducts';
import { buyInPlay, listenToPlay, ownedInPlay, playFailure, type Plan, type PlayFailure } from './play';

const purchasesKey = ['play-purchases'];

const buyingSession = createStore<number | null>(null);

export const useBuying = (): boolean => buyingSession.use() === sessionNumber();

type SheetAnswer = { tokens: string[] } | { failure: PlayFailure };

/** Google can answer through the call, its listeners or both. */
let answerSheet: ((answer: SheetAnswer) => void) | null = null;

/** By session, the purchases that gave Pro, or whose refusal the person has read. Only a new try to buy sends them again. */
const settled = new Set<string>();

/** By session, what was bought here while DipCatch could not answer. Sent again as new, so the person hears the answer. */
const unheard = new Set<string>();

/** What the person read since the last try to buy. A recovery round can be first with the same answer. */
const told = new Set<string>();

let lastTurn: Promise<unknown> = Promise.resolve();

/** On every screen while somebody is signed in: DipCatch hears of each purchase, also of one that never got an answer. */
export function usePlayPurchases(): void {
    // Without data, an invalidation joins the running round, and that one may have listed the purchases before this one.
    useQuery({ queryKey: purchasesKey, queryFn: sendOwned, staleTime: 5 * 60_000, initialData: true, initialDataUpdatedAt: 0 });

    useEffect(
        () =>
            listenToPlay(
                (tokens) => (answerSheet === null ? sendOwnedAgain() : answerSheet({ tokens })),
                (failure) => answerSheet?.({ failure }),
            ),
        [],
    );
}

export function sendOwnedAgain(): void {
    void queryClient.invalidateQueries({ queryKey: purchasesKey });
}

async function sendOwned(): Promise<true> {
    const session = sessionNumber();
    // All of them get their turn, also after one that fails.
    await Promise.all((await ownedInPlay()).map((token) => confirm(token, session, true)));

    return true;
}

export async function buy(plan: Plan): Promise<void> {
    const session = sessionNumber();

    if (buyingSession.get() === session) {
        return;
    }

    buyingSession.set(session);
    told.clear();

    try {
        await buyFor(session, plan);
    } catch (error) {
        tell(session, t('state.failed'), errorText(error));
    } finally {
        if (buyingSession.get() === session) {
            buyingSession.set(null);
        }

        sendOwnedAgain();
    }
}

async function buyFor(session: number, plan: Plan): Promise<void> {
    // The screen can show an account from before Pro started elsewhere, or from before a purchase that is being checked now.
    const { can_buy: canBuy, play_account_id: accountId } = (await lastTurn.then(currentAccount)).billing;

    if (!canBuy || accountId === null || session !== sessionNumber()) {
        return;
    }

    const answer = await openSheet(plan, accountId);

    if ('failure' in answer) {
        if (answer.failure !== 'cancelled') {
            tell(session, t('state.failed'), t(answer.failure === 'no_connection' ? 'pro.noConnection' : 'pro.failed'));
        }

        return;
    }

    for (const token of answer.tokens) {
        try {
            await confirm(token, session, false);
        } catch {
            tell(session, t('pro.paid'), t('pro.paidText'));
        }
    }
}

function openSheet(plan: Plan, accountId: string): Promise<SheetAnswer> {
    return new Promise((resolve) => {
        const answer = (given: SheetAnswer): void => {
            if (answerSheet === answer) {
                answerSheet = null;
            }

            resolve(given);
        };

        answerSheet = answer;
        buyInPlay(plan, accountId).then(
            // Empty means that it failed or was closed. The listener hears which, and can be a moment later.
            (tokens) => (tokens.length > 0 ? answer({ tokens }) : setTimeout(() => answer({ tokens }), 1_000)),
            (error: unknown) => answer({ failure: playFailure(error) }),
        );
    });
}

function tell(session: number, title: string, text: string): void {
    if (session === sessionNumber()) {
        Alert.alert(title, text);
    }
}

/** One at a time: the same purchase can come in from the sheet and from the list. */
function confirm(token: string, session: number, recovery: boolean): Promise<void> {
    const turn = lastTurn.then(() => send(token, session, recovery));
    lastTurn = turn.catch(() => undefined);

    return turn;
}

async function send(token: string, session: number, recovery: boolean): Promise<void> {
    const key = `${session} ${token}`;

    if (session !== sessionNumber() || (recovery && settled.has(key))) {
        return;
    }

    const { result, message } = await ask(token, session, recovery && !unheard.has(key)).catch((error: unknown) => {
        if (!recovery) {
            unheard.add(key);
        }

        throw error;
    });
    unheard.delete(key);

    if (session !== sessionNumber()) {
        return;
    }

    if (result === 'pro' || (result === 'refused' && message)) {
        settled.add(key);
    }

    if (message && !told.has(`${key} ${message}`)) {
        told.add(`${key} ${message}`);
        Alert.alert(t('pro.title'), message);
    }
}

async function ask(token: string, session: number, recovery: boolean): Promise<{ result: string; message: string | null }> {
    try {
        const { billing, ...answer } = await api.confirmPurchase(token, recovery);
        await keepBilling(billing, session);

        return answer;
    } catch (error) {
        if (error instanceof ApiError && error.code === 'purchase_refused') {
            // The message is empty when there is nothing new to tell.
            if (error.message && session === sessionNumber()) {
                // The account may have Pro from elsewhere.
                refreshProducts();
            }

            return { result: 'refused', message: error.message };
        }

        throw error;
    }
}
