import { router } from '@inertiajs/react';
import { RequestFailed } from './http';
import { route } from './routes';

/**
 * The two-factor secret and the backup codes come from here and stay in the
 * state of a component. As page props the browser would keep them in its
 * history, and without `no-store` in its cache.
 */
export async function getSecret(url: string): Promise<unknown> {
    const response = await fetch(url, {
        cache: 'no-store',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const body = await response.json().catch(() => null) as unknown;

    if (! response.ok) {
        throw new RequestFailed(response.status, body);
    }

    return body;
}

/**
 * True when the server wants the password again. This then opens the security
 * page, which asks for it and comes back.
 */
export function askedForPassword(error: unknown): boolean {
    const status = typeof error === 'object' && error !== null && 'status' in error ? error.status : null;

    if (status !== 423) {
        return false;
    }

    router.visit(route('security.edit'));

    return true;
}
