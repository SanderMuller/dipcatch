import { browser } from 'wxt/browser';

/**
 * The signed-in session, in `storage.local` only, never synced. Only the
 * background script reads it.
 */
export interface StoredTokens {
    accessToken: string;
    refreshToken: string | null;
    /** Epoch milliseconds. */
    expiresAt: number;
}

const KEY = 'dipcatch.tokens';

export async function readTokens(): Promise<StoredTokens | null> {
    const stored = await browser.storage.local.get(KEY);
    const tokens = stored[KEY] as StoredTokens | undefined;

    return tokens !== undefined && typeof tokens.accessToken === 'string' ? tokens : null;
}

export async function writeTokens(tokens: StoredTokens): Promise<void> {
    await browser.storage.local.set({ [KEY]: tokens });
}

export async function clearTokens(): Promise<void> {
    await browser.storage.local.remove(KEY);
}

export function tokensFromResponse(body: unknown, now: number = Date.now()): StoredTokens {
    if (typeof body !== 'object' || body === null) {
        throw new Error('The token response was empty.');
    }

    const data = body as { access_token?: unknown; refresh_token?: unknown; expires_in?: unknown };

    if (typeof data.access_token !== 'string' || data.access_token === '') {
        throw new Error('The token response had no access token.');
    }

    const expiresIn = typeof data.expires_in === 'number' ? data.expires_in : 3600;

    return {
        accessToken: data.access_token,
        refreshToken: typeof data.refresh_token === 'string' ? data.refresh_token : null,
        // A minute early, so a request never leaves with a token that dies on the way.
        expiresAt: now + Math.max(0, expiresIn - 60) * 1000,
    };
}
