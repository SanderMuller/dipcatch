import { ApiError } from './errors';

export interface Answer {
    ok: boolean;
    status: number;
    retryAfter: number | null;
    /** Undefined when the answer is empty or not JSON. */
    body: unknown;
}

/**
 * `fetch` with a time limit on the whole answer. A request that gets none
 * throws the `offline` or the `timeout` error, except when the caller
 * cancelled it.
 */
export async function send(url: string, init: RequestInit, timeoutMs: number, signal?: AbortSignal): Promise<Answer> {
    const controller = new AbortController();
    const abort = (): void => controller.abort();
    let timedOut = false;
    const timer = setTimeout(() => {
        timedOut = true;
        abort();
    }, timeoutMs);

    if (signal?.aborted === true) {
        abort();
    }

    signal?.addEventListener('abort', abort);

    try {
        const response = await fetch(url, { ...init, signal: controller.signal });
        const retryAfter = response.headers.get('Retry-After') ?? '';

        return {
            ok: response.ok,
            status: response.status,
            retryAfter: /^\d+$/.test(retryAfter) ? Number(retryAfter) : null,
            body: parse(await response.text()),
        };
    } catch (error) {
        if (signal?.aborted === true) {
            throw error;
        }

        throw timedOut ? ApiError.timeout() : ApiError.offline();
    } finally {
        clearTimeout(timer);
        signal?.removeEventListener('abort', abort);
    }
}

function parse(text: string): unknown {
    try {
        return JSON.parse(text);
    } catch {
        return undefined;
    }
}
