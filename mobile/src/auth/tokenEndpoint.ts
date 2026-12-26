import { ApiError } from '../api/errors';
import { send } from '../api/http';
import { config } from '../config';
import type { Tokens } from './storage';

/** The server refused the code or the refresh token. Trying again does not help. */
export class SignInRefused extends Error {}

export async function requestTokens(form: Record<string, string>): Promise<Tokens> {
    const answer = await send(
        `${config.apiUrl}/oauth/token`,
        {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ client_id: config.clientId, ...form }).toString(),
        },
        20_000,
    );

    if (answer.status === 400 || answer.status === 401) {
        throw new SignInRefused('DipCatch refused the sign-in.');
    }

    if (!answer.ok) {
        throw ApiError.from(answer);
    }

    const tokens = tokensFrom(answer.body);

    if (tokens === null) {
        // Not DipCatch's answer, but for example the sign-in page of a public network.
        throw ApiError.offline();
    }

    return tokens;
}

function tokensFrom(body: unknown): Tokens | null {
    const data = (body ?? {}) as { access_token?: unknown; refresh_token?: unknown; expires_in?: unknown };

    if (typeof data.access_token !== 'string' || data.access_token === '') {
        return null;
    }

    const expiresIn = typeof data.expires_in === 'number' ? data.expires_in : 3600;

    return {
        accessToken: data.access_token,
        refreshToken: typeof data.refresh_token === 'string' ? data.refresh_token : null,
        // A minute early, so a request never leaves with a token that dies on the way.
        expiresAt: Date.now() + Math.max(0, expiresIn - 60) * 1000,
    };
}
