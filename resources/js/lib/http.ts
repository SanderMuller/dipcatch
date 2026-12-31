import { router } from '@inertiajs/react';

/**
 * JSON requests for the parts of a page that answer while the person waits: a
 * search, a shop check. A change to what is stored goes through Inertia's
 * router instead, which refreshes the page's props.
 */

export type ValidationErrors = Record<string, string[]>;

export class RequestFailed extends Error {
    public constructor(public readonly status: number, public readonly body: unknown) {
        super(`Request failed with status ${status}`);
        this.name = 'RequestFailed';
    }

    /** The messages of a 422, by field. */
    public get errors(): ValidationErrors {
        const body = this.body;

        return typeof body === 'object' && body !== null && 'errors' in body ? body.errors as ValidationErrors : {};
    }

    public firstError(field?: string): string | null {
        const errors = this.errors;
        const messages = field === undefined ? Object.values(errors)[0] : errors[field];

        return messages?.[0] ?? null;
    }
}

export async function getJson<T>(url: string, signal?: AbortSignal): Promise<T> {
    return answerOf<T>(await send('GET', url, undefined, signal));
}

export async function postJson<T>(url: string, data: Record<string, unknown> = {}, signal?: AbortSignal): Promise<T> {
    return answerOf<T>(await send('POST', url, data, signal));
}

/**
 * For a request whose answer changes nothing on the page. A failure stays in
 * the console. It also goes through when the same click opens another page.
 */
export function sendQuietly(url: string, data: Record<string, unknown> = {}): void {
    send('POST', url, data, undefined, true).catch((error: unknown) => {
        console.error(`${url} failed`, error);
    });
}

export function isAborted(error: unknown): boolean {
    return error instanceof DOMException && error.name === 'AbortError';
}

type Answer = { status: number; body: unknown };

/** An answer without JSON did not come from the action: a login page of the network, or a proxy's own. */
function answerOf<T>({ status, body }: Answer): T {
    if (body === undefined) {
        throw new RequestFailed(status, body);
    }

    return body as T;
}

/** A change makes a page that `<Link prefetch>` loaded before it out of date. */
async function send(method: string, url: string, data?: Record<string, unknown>, signal?: AbortSignal, keepalive = false): Promise<Answer> {
    try {
        return await request(method, url, data, signal, keepalive);
    } finally {
        if (method !== 'GET') {
            router.flushAll();
        }
    }
}

async function request(method: string, url: string, data: Record<string, unknown> | undefined, signal: AbortSignal | undefined, keepalive: boolean): Promise<Answer> {
    const response = await fetch(url, {
        method,
        keepalive,
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            // Laravel then answers a signed-out session with a 401 rather than
            // the sign-in page, and does not take this for the last page visited.
            'X-Requested-With': 'XMLHttpRequest',
            ...(data === undefined ? {} : { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() }),
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
        ...(signal === undefined ? {} : { signal }),
    });
    const body = parse(await response.text());

    if (! response.ok) {
        throw new RequestFailed(response.status, body);
    }

    return { status: response.status, body };
}

/** `undefined` for a text that is no JSON; an empty one is not either. */
function parse(text: string): unknown {
    try {
        return JSON.parse(text);
    } catch {
        return undefined;
    }
}

/** Laravel sets this cookie on every response, so it stays right after signing in. */
function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? '' : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}
