import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { timedRequest } from './failures';

/** For `createInertiaApp`. */
export const inertiaDefaults = {
    // For `<Link prefetch>`. The delay leaves out a pointer that only crosses
    // the link, as over a grid of cards. A loaded page is kept just long
    // enough to click: prices, alerts and the list change behind it.
    prefetch: { hoverDelay: 150, cacheFor: 5_000 },
    // A copy for each visit. Inertia marks an early load in the headers object
    // of the link, so a later click on that link would also say it is one, and
    // the server would neither count the page nor go back to it.
    visitOptions: (_href: string, { headers }: VisitOptions): VisitOptions => ({ headers: { ...headers } }),
};

/** Keeps pages loaded early right, and has them counted once somebody opens them. */
export function handleEarlyPages(): void {
    // Both: a page can also be loaded while the change is on its way.
    router.on('start', ({ detail: { visit } }) => {
        forgetAfter(visit.method);
    });
    router.on('finish', ({ detail: { visit } }) => {
        forgetAfter(visit.method);
    });

    router.on('navigate', ({ detail: { cached } }) => {
        if (cached !== true) {
            return;
        }

        // `RecordPageView` does not count the early load, and counts this one.
        router.reload({
            ...timedRequest,
            headers: { ...timedRequest.headers, 'X-Opened-Early-Page': 'true' },
            only: ['bell', 'shoppingMenu'],
        });
    });
}

function forgetAfter(method: string): void {
    if (method !== 'get') {
        router.flushAll();
    }
}
