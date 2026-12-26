import { firstLink } from './shopLink';

export interface Share {
    /** Null when the shared text holds no link. */
    link: string | null;
}

let waiting: { number: string; share: Share } | null = null;
let shares = 0;

/**
 * Keeps what another app shared until the Add screen takes it, also while
 * somebody signs in first. Returns the screen that takes it, for a product
 * when it is a shop for that product.
 */
export function keepShare(text: string, productId: string | null = null): string {
    waiting = { number: String(++shares), share: { link: firstLink(text) } };

    return `/add?share=${waiting.number}${productId === null ? '' : `&product=${productId}`}`;
}

/** Only once, so going back to the screen does not start it again. */
export function takeShare(number: string): Share | null {
    if (waiting?.number !== number) {
        return null;
    }

    const { share } = waiting;
    waiting = null;

    return share;
}
