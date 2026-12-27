import { openAuthSessionAsync } from 'expo-web-browser';
import { config } from '../config';
import { challengeFor, createState, createVerifier } from './pkce';
import { startSession } from './session';
import { storedPendingSignIn } from './storage';
import { requestTokens, SignInRefused } from './tokenEndpoint';

/** What the website adds to the redirect. */
export interface Redirect {
    code?: string;
    state?: string;
    error?: string;
}

/** `ignored`: this redirect does not belong to a sign-in that this app started. */
export type SignInResult = 'signedIn' | 'refused' | 'ignored';

const HOUR = 60 * 60 * 1000;

let finishing: { state: string; result: Promise<SignInResult> } | null = null;

/**
 * Opens the website's sign-in page. On Android the redirect reaches the
 * `oauth` route, also when the app was closed in the meantime. This function
 * only finishes the sign-in itself when the browser hands back the redirect,
 * and then both share one exchange.
 */
export async function openSignIn(): Promise<void> {
    const pending = { verifier: createVerifier(), state: createState(), startedAt: Date.now() };
    storedPendingSignIn.write(pending);

    const query = new URLSearchParams({
        client_id: config.clientId,
        redirect_uri: config.redirectUri,
        response_type: 'code',
        scope: config.scope,
        state: pending.state,
        code_challenge: await challengeFor(pending.verifier),
        code_challenge_method: 'S256',
    });
    const result = await openAuthSessionAsync(`${config.apiUrl}/oauth/authorize?${query.toString()}`, config.redirectUri);

    if (result.type === 'success') {
        await finishSignIn(Object.fromEntries(new URLSearchParams(result.url.split('?')[1])));
    }
}

/**
 * Trades the redirect for a session. A redirect without the right `state`
 * exchanges nothing: another app could have sent it. An exchange that ends after
 * the user started again changes nothing either. Throws when the server
 * cannot be reached; the same redirect can then be tried again.
 */
export function finishSignIn(redirect: Redirect): Promise<SignInResult> {
    const { state } = redirect;

    if (state === undefined) {
        return Promise.resolve('ignored');
    }

    if (finishing?.state !== state) {
        const mine = { state, result: exchange(redirect) };
        finishing = mine;
        mine.result.catch(() => {
            if (finishing === mine) {
                finishing = null;
            }
        });
    }

    return finishing.result;
}

async function exchange({ code, state }: Redirect): Promise<SignInResult> {
    const pending = storedPendingSignIn.read();

    if (pending === null || pending.state !== state || Math.abs(Date.now() - pending.startedAt) > HOUR) {
        return 'ignored';
    }

    if (code === undefined) {
        storedPendingSignIn.clear();

        return 'refused';
    }

    try {
        const tokens = await requestTokens({
            grant_type: 'authorization_code',
            redirect_uri: config.redirectUri,
            code_verifier: pending.verifier,
            code,
        });

        if (storedPendingSignIn.read()?.state !== state) {
            return 'ignored';
        }

        storedPendingSignIn.clear();
        startSession(tokens);

        return 'signedIn';
    } catch (error) {
        if (error instanceof SignInRefused) {
            if (storedPendingSignIn.read()?.state !== state) {
                return 'ignored';
            }

            storedPendingSignIn.clear();

            return 'refused';
        }

        throw error;
    }
}
