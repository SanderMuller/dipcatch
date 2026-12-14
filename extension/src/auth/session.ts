import { browser } from 'wxt/browser';
import { config } from '../shared/config';
import { challengeFor, createState, createVerifier } from './pkce';
import { clearTokens, readTokens, tokensFromResponse, writeTokens, type StoredTokens } from './tokens';

/**
 * Sign-in through the browser's own auth window, with PKCE.
 *
 * This module is the only place that uses `identity`. Safari has no
 * `launchWebAuthFlow`, so a later Safari build replaces this module alone.
 */

class SignInFailed extends Error {}

export async function signIn(): Promise<void> {
    if (config.clientId === '') {
        throw new SignInFailed('This build has no OAuth client id.');
    }

    const verifier = createVerifier();
    const state = createState();
    const redirectUri = browser.identity.getRedirectURL();

    const authorizeUrl = new URL(`${config.apiUrl}/oauth/authorize`);
    authorizeUrl.search = new URLSearchParams({
        client_id: config.clientId,
        redirect_uri: redirectUri,
        response_type: 'code',
        scope: config.scope,
        state,
        code_challenge: await challengeFor(verifier),
        code_challenge_method: 'S256',
    }).toString();

    let finalUrl: string | undefined;

    try {
        finalUrl = await browser.identity.launchWebAuthFlow({ url: authorizeUrl.toString(), interactive: true });
    } catch (error) {
        // Closed by the user, or stopped on a page that never redirects back
        // (the verify-e-mail notice, for one).
        throw new SignInFailed(error instanceof Error ? error.message : 'Sign-in did not finish.');
    }

    const returned = new URL(finalUrl ?? '');
    const code = returned.searchParams.get('code');

    if (returned.searchParams.get('state') !== state || code === null) {
        throw new SignInFailed('Sign-in did not finish.');
    }

    const tokens = await requestTokens({
        grant_type: 'authorization_code',
        client_id: config.clientId,
        redirect_uri: redirectUri,
        code_verifier: verifier,
        code,
    });

    await writeTokens(tokens);
}

/**
 * A usable access token: the stored one, refreshed first when it has
 * expired or `forceRefresh` is set. Null when the session is over; throws
 * when the token endpoint cannot be reached.
 */
let inFlight: Promise<StoredTokens | null> | null = null;

export async function accessToken(forceRefresh = false): Promise<string | null> {
    const tokens = await readTokens();

    if (tokens === null) {
        return null;
    }

    if (!forceRefresh && tokens.expiresAt > Date.now()) {
        return tokens.accessToken;
    }

    // Passport rotates the refresh token on use: two tabs refreshing at once
    // would sign the second one out. They share one refresh instead.
    inFlight ??= refresh(tokens).finally(() => {
        inFlight = null;
    });
    const refreshed = await inFlight;

    return refreshed?.accessToken ?? null;
}

export async function isSignedIn(): Promise<boolean> {
    return (await readTokens()) !== null;
}

async function refresh(tokens: StoredTokens): Promise<StoredTokens | null> {
    if (tokens.refreshToken === null) {
        await clearTokens();

        return null;
    }

    try {
        const fresh = await requestTokens({
            grant_type: 'refresh_token',
            client_id: config.clientId,
            refresh_token: tokens.refreshToken,
            scope: config.scope,
        });

        await writeTokens(fresh);

        return fresh;
    } catch (error) {
        if (error instanceof SignInFailed) {
            // Revoked or expired: the session is over.
            await clearTokens();

            return null;
        }

        throw error;
    }
}

async function requestTokens(form: Record<string, string>): Promise<StoredTokens> {
    const response = await fetch(`${config.apiUrl}/oauth/token`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(form).toString(),
        signal: AbortSignal.timeout(20_000),
    });

    if (response.status === 400 || response.status === 401) {
        throw new SignInFailed('DipCatch refused the sign-in.');
    }

    if (!response.ok) {
        throw new Error(`The token endpoint answered ${response.status}.`);
    }

    return tokensFromResponse(await response.json());
}
