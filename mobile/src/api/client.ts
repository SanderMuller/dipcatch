import { accessToken, endSession, sessionNumber } from '../auth/session';
import { config } from '../config';
import { language } from '../i18n';
import { ApiError } from './errors';
import { send, type Answer } from './http';
import type { Account } from './types';
import { updateRequired } from './update';

const TIMEOUT_MS = 20_000;

interface Options {
    body?: unknown;
    signal?: AbortSignal;
    timeoutMs?: number;
}

/** Every call to `/api/mobile/v1` goes through here. */
async function request<T>(method: string, path: string, options: Options = {}): Promise<T> {
    const session = sessionNumber();
    let token = await accessToken();
    let answer = token === null ? null : await sendAs(token, method, path, options);

    // Never repeat a request of an ended session with the token of the next one.
    if (answer?.status === 401 && session === sessionNumber()) {
        token = await accessToken(token);
        answer = token === null ? null : await sendAs(token, method, path, options);
    }

    if (answer === null || answer.status === 401) {
        endSession({ byServer: true, session });

        throw new ApiError('unauthenticated', 'Signed out.', 401);
    }

    if (!answer.ok) {
        const error = ApiError.from(answer);

        if (error.code === 'app_outdated') {
            updateRequired.set(true);
        }

        throw error;
    }

    if (answer.status === 204) {
        return undefined as T;
    }

    if (answer.body === undefined) {
        // Not DipCatch's answer, but for example the sign-in page of a public network.
        throw ApiError.offline();
    }

    return answer.body as T;
}

function sendAs(token: string, method: string, path: string, options: Options): Promise<Answer> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Accept-Language': language.get(),
        Authorization: `Bearer ${token}`,
        'X-DipCatch-App': `android/${config.version}/${config.versionCode}`,
    };

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    return send(
        `${config.apiUrl}/api/mobile/v1/${path}`,
        { method, headers, body: options.body === undefined ? undefined : JSON.stringify(options.body) },
        options.timeoutMs ?? TIMEOUT_MS,
        options.signal,
    );
}

export const api = {
    account: (signal?: AbortSignal): Promise<Account> => request('GET', 'me', { signal }),
    revokeToken: (): Promise<void> => request('DELETE', 'token', { timeoutMs: 5_000 }),
};
