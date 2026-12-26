import { t, type TextKey } from '../i18n';
import type { Answer } from './http';

/** `offline`, `timeout` and `server_error` are the app's own; the rest are the server's `ExtensionErrorCode`. */
export type ErrorCode = 'offline' | 'timeout' | 'server_error' | (string & {});

/** Codes the app words itself, because the server's text names the browser extension or an upgrade. */
const OWN_WORDS: Record<string, TextKey> = {
    offline: 'error.offline',
    timeout: 'error.timeout',
    server_error: 'error.server_error',
    unauthenticated: 'error.unauthenticated',
    missing_scope: 'error.missing_scope',
    verify_email: 'error.verify_email',
    plan_limit: 'error.plan_limit',
};

/** A refusal from the API, or a failure to reach it, in one shape. */
export class ApiError extends Error {
    constructor(
        public readonly code: ErrorCode,
        message: string,
        public readonly status: number,
        public readonly actions: string[] = [],
        public readonly details: Record<string, unknown> = {},
        public readonly retryAfter: number | null = null,
    ) {
        super(message);
        this.name = 'ApiError';
    }

    static offline(): ApiError {
        return new ApiError('offline', 'DipCatch cannot be reached.', 0);
    }

    static timeout(): ApiError {
        return new ApiError('timeout', 'DipCatch took too long to answer.', 0);
    }

    /** A body in the API's shape keeps its code. Any other body, such as a proxy's page, becomes `server_error`. */
    static from(answer: Answer): ApiError {
        const error = isObject(answer.body) && isObject(answer.body.error) ? answer.body.error : {};

        if (typeof error.code !== 'string' || typeof error.message !== 'string') {
            return new ApiError('server_error', `DipCatch answered ${answer.status}.`, answer.status, [], {}, answer.retryAfter);
        }

        return new ApiError(
            error.code,
            error.message,
            answer.status,
            Array.isArray(error.actions) ? error.actions.filter((action) => typeof action === 'string') : [],
            isObject(error.details) ? error.details : {},
            answer.retryAfter,
        );
    }
}

function isObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null;
}

/** What to tell a person about any failure. */
export function errorText(error: unknown): string {
    if (!(error instanceof ApiError)) {
        return t('error.server_error');
    }

    const own = OWN_WORDS[error.code];

    return own === undefined ? error.message : t(own);
}
