import { router } from '@inertiajs/react';
import type { HttpExceptionResponse } from '@inertiajs/core';
import { RequestFailed, isAborted } from './http';
import { toastFailure, toastOnce } from './toast';

const OFFLINE = 'DipCatch could not be reached. Check your connection and try again.';

/**
 * What a person sees when a request fails. Inertia's default puts the raw
 * error page in a full-screen dialog; a toast says the action did not work and
 * leaves the page usable. Opening a page that answers with an error shows that
 * error page, as a plain link would.
 */
export function handleFailedVisits(): void {
    // Only one page opens at a time: a second click takes over from the first.
    let opening: { id: string; url: string } | null = null;

    router.on('start', ({ detail: { visit } }) => {
        if (! visit.async) {
            opening = visit.method === 'get' && visit.only.length === 0 ? { id: visit.id, url: visit.url.href } : null;
        }
    });

    router.on('finish', ({ detail: { visit } }) => {
        if (opening?.id === visit.id) {
            opening = null;
        }
    });

    router.on('httpException', (event) => {
        event.preventDefault();

        if (opening === null) {
            showFailedStatus(event.detail.response.status);
        } else {
            window.location.assign(opening.url);
        }
    });

    router.on('networkError', (event) => {
        event.preventDefault();
        toastFailure(OFFLINE);
    });
}

/**
 * For a request a timer sends. It fails in silence, as nobody asked for it,
 * unless the page itself is over: the session ended or a new version is live.
 * `AnswerBackgroundRequests` then answers 401, so the page in use stays open.
 */
export const timedRequest = {
    headers: { 'X-Timed-Request': 'true' },
    onHttpException: ({ status }: HttpExceptionResponse): false => {
        if (hasExpired(status)) {
            showFailedStatus(status);
        }

        return false;
    },
    onNetworkError: (): false => false,
};

/** For a `catch` around the helpers in `http.ts`. */
export function showRequestError(error: unknown): void {
    if (isAborted(error)) {
        return;
    }

    if (error instanceof RequestFailed) {
        const message = error.status === 422 ? error.firstError() : null;

        if (message === null) {
            showFailedStatus(error.status);
        } else {
            toastFailure(message);
        }

        return;
    }

    console.error(error);
    toastFailure(OFFLINE);
}

function hasExpired(status: number): boolean {
    return status === 401 || status === 419;
}

function showFailedStatus(status: number): void {
    if (hasExpired(status)) {
        toastOnce({
            variant: 'warning',
            heading: 'This page has expired',
            text: 'Reload it to go on.',
            onAction: { label: 'Reload', run: () => {
                window.location.reload();
            } },
        });

        return;
    }

    if (status === 429) {
        toastFailure('That was too often in a short time. Wait a minute and try again.');

        return;
    }

    toastFailure();
}
