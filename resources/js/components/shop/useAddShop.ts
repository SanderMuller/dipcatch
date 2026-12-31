import { router } from '@inertiajs/react';
import type { VisitOptions } from '@inertiajs/core';
import { useState } from 'react';
import { route } from '@/lib/routes';
import type { ShopProbe } from '@/lib/useShopProbe';

type AddShop = {
    /** Which of the two is being sent. */
    sending: 'shop' | 'link' | null;
    add: () => void;
    keepLink: () => void;
};

/**
 * Adds what a check found: the shop of a preview, or the page of an error as
 * a link. A preview that is no longer good is checked once more, which says
 * what is the matter now. At the plan's limit the server sends a toast and
 * the preview stays.
 */
export function useAddShop({ productId, probe, only = [], onAdded }: {
    productId: string;
    probe: ShopProbe;
    /** Without this all props of the page load again. */
    only?: string[] | undefined;
    onAdded: () => void;
}): AddShop {
    const [sending, setSending] = useState<AddShop['sending']>(null);

    const options = (kind: 'shop' | 'link'): VisitOptions => ({
        only,
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            setSending(kind);
        },
        onFinish: () => {
            setSending(null);
        },
        onSuccess: onAdded,
        onError: (errors) => {
            if (errors.limit === undefined) {
                probe.again();
            }
        },
    });

    return {
        sending,
        add: () => {
            if (sending === null && probe.result?.state === 'preview') {
                router.post(route('app.products.shops.store', { product: productId }), { draft: probe.result.draft }, options('shop'));
            }
        },
        keepLink: () => {
            if (sending === null && probe.result?.state === 'error' && probe.result.error.linkToken !== null) {
                router.post(route('app.products.shops.keep-link', { product: productId }), { token: probe.result.error.linkToken }, options('link'));
            }
        },
    };
}
