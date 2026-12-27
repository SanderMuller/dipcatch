import { Image } from 'expo-image';
import { queryClient } from '../api/queryClient';
import { config } from '../config';
import { reportCrash } from '../crash';
import { wipeCache } from '../db/cache';
import { wipeOutbox } from '../db/outbox';
import { createStore } from '../store';
import { storedTokens, type Tokens } from './storage';
import { requestTokens, SignInRefused } from './tokenEndpoint';

export interface Session {
    signedIn: boolean;
    /** The server ended the last session: the sign-in screen says so. */
    endedByServer: boolean;
}

const session = createStore<Session>({ signedIn: storedTokens.read() !== null, endedByServer: false });

/** Goes up when a session starts or ends, so late work can see that it belongs to an earlier one. */
let number = 0;

let refreshing: { session: number; token: Promise<string | null> } | null = null;

export const useSession = session.use;

export function sessionNumber(): number {
    return number;
}

export function isSignedIn(): boolean {
    return session.get().signedIn;
}

export function startSession(tokens: Tokens): void {
    number++;
    wipe();
    storedTokens.write(tokens);
    session.set({ signedIn: true, endedByServer: false });
}

/** Does nothing for a session that is over already. */
export function endSession({ byServer, session: ending = number }: { byServer: boolean; session?: number }): void {
    if (ending !== number) {
        return;
    }

    number++;
    storedTokens.clear();
    session.set({ signedIn: false, endedByServer: byServer });
    wipe();
}

function wipe(): void {
    queryClient.clear();
    wipeCache();
    wipeOutbox();
    // The pictures of the products are a copy too.
    void Promise.all([Image.clearMemoryCache(), Image.clearDiskCache()]).catch(reportCrash);
}

/**
 * A token to send, refreshed first when it has expired or when it is the one
 * the server just `rejected`. Null when the session is over. Throws when the
 * server cannot be reached: that does not end a session.
 */
export async function accessToken(rejected: string | null = null): Promise<string | null> {
    const tokens = storedTokens.read();

    if (tokens === null) {
        return null;
    }

    if (tokens.accessToken !== rejected && tokens.expiresAt > Date.now()) {
        return tokens.accessToken;
    }

    // Passport takes a refresh token once: two refreshes at the same time would end the session.
    if (refreshing?.session !== number) {
        const mine = { session: number, token: refresh(tokens) };
        refreshing = mine;
        const forget = (): void => {
            if (refreshing === mine) {
                refreshing = null;
            }
        };
        mine.token.then(forget, forget);
    }

    return refreshing.token;
}

async function refresh(tokens: Tokens): Promise<string | null> {
    const mine = number;

    if (tokens.refreshToken === null) {
        endSession({ byServer: true, session: mine });

        return null;
    }

    try {
        const fresh = await requestTokens({
            grant_type: 'refresh_token',
            refresh_token: tokens.refreshToken,
            scope: config.scope,
        });

        if (mine !== number) {
            return null;
        }

        storedTokens.write(fresh);

        return fresh.accessToken;
    } catch (error) {
        if (error instanceof SignInRefused) {
            endSession({ byServer: true, session: mine });

            return null;
        }

        throw error;
    }
}
