import { clearSharedPayloads, getSharedPayloads } from 'expo-sharing';
import { keepShare } from './incomingShare';

const PRODUCTS = '/';
const PRODUCT = /^\/app\/products\/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})(?:$|[/.])/i;
const NEXT_STEPS = /^\/app\/products\/create\/?\?(?:.*&)?product=([0-9a-f-]{36})(?:$|[&#])/i;
const ADD = new Set(['/app/products/create', '/app/products/create-manual']);

/**
 * The screen for a page of the website, for app links and for alerts. An
 * unknown page opens the products: sent back to the browser, it would only
 * open the app again.
 */
export function screenForPage(path: string): string {
    const page = path.replace(/[?#].*$/, '').replace(/\/+$/, '');
    // The website goes on with a product that was just added: more shops, then an alert.
    const product = PRODUCT.exec(page) ?? NEXT_STEPS.exec(path);

    if (product !== null) {
        return `/product/${product[1]?.toLowerCase()}`;
    }

    if (ADD.has(page)) {
        return '/add';
    }

    return page === '/app/shopping-list' ? '/shopping-list' : PRODUCTS;
}

/** The screen for anything that Android opens the app with. */
export function screenForSystemPath(url: string): string {
    const [, scheme, host = '', rest = ''] = /^([\w.+-]+):\/\/([^/?#]*)(.*)$/.exec(url) ?? [];

    // Android's own links have a scheme and a host. The router would open anything else as a screen of its own.
    if (scheme === undefined) {
        return PRODUCTS;
    }

    if (scheme === 'https' || scheme === 'http') {
        return screenForPage(rest);
    }

    // The website's redirect after signing in: `config.redirectUri`.
    if (host === 'oauth') {
        return rest.startsWith('?') ? `/oauth${rest}` : '/oauth';
    }

    return host === 'expo-sharing' ? screenForShare() : PRODUCTS;
}

function screenForShare(): string {
    const texts = getSharedPayloads().map((payload) => payload.value);
    clearSharedPayloads();

    return texts.length === 0 ? PRODUCTS : keepShare(texts.join('\n'));
}
