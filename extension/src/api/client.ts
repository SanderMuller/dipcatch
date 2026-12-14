import { ApiError } from './errors';
import type { Account, PagePreview, ProductSummary, ShopPreview, TrackedOnHost } from './types';

/** Spec section 6: after this the popup leaves the loading state. */
const TIMEOUT_MS = 20_000;

interface TokenSource {
    /** A usable token, refreshed when `forceRefresh` is set. Null when signed out. */
    (forceRefresh: boolean): Promise<string | null>;
}

/**
 * The typed client for `/api/extension/v1`. Runs in the background script
 * only: it is the one place that holds the token.
 */
export class ApiClient {
    constructor(
        private readonly baseUrl: string,
        private readonly token: TokenSource,
        private readonly fetcher: typeof fetch = (...args) => fetch(...args),
    ) {}

    me(): Promise<Account> {
        return this.request('GET', 'me');
    }

    tracked(host: string): Promise<TrackedOnHost> {
        return this.request('GET', `tracked?${new URLSearchParams({ host }).toString()}`);
    }

    knownShops(): Promise<{ hosts: string[]; product_paths: Record<string, string> }> {
        return this.request('GET', 'shops');
    }

    previewPage(url: string, variantKey: string | null = null): Promise<PagePreview> {
        return this.request('POST', 'pages/preview', { url, variant_key: variantKey });
    }

    async storeProduct(draft: string, title: string | null = null): Promise<ProductSummary> {
        const body = await this.request<{ product: ProductSummary }>('POST', 'products', { draft, title });

        return body.product;
    }

    previewShop(productId: string, url: string, variantKey: string | null = null): Promise<ShopPreview> {
        return this.request('POST', `products/${encodeURIComponent(productId)}/shops/preview`, { url, variant_key: variantKey });
    }

    async storeShop(productId: string, draft: string): Promise<ProductSummary> {
        const body = await this.request<{ product: ProductSummary }>('POST', `products/${encodeURIComponent(productId)}/shops`, { draft });

        return body.product;
    }

    async keepAsLink(productId: string, url: string): Promise<ProductSummary> {
        const body = await this.request<{ product: ProductSummary }>('POST', `products/${encodeURIComponent(productId)}/shops`, { keep_as_link: true, url });

        return body.product;
    }

    async revokeToken(): Promise<void> {
        await this.request('DELETE', 'token');
    }

    private async request<T>(method: string, path: string, body?: unknown): Promise<T> {
        let response = await this.send(method, path, body, false);

        if (response.status === 401) {
            response = await this.send(method, path, body, true);
        }

        if (!response.ok) {
            throw await ApiError.fromResponse(response);
        }

        if (response.status === 204) {
            return undefined as T;
        }

        return (await response.json()) as T;
    }

    private async send(method: string, path: string, body: unknown, forceRefresh: boolean): Promise<Response> {
        const token = await this.token(forceRefresh);

        if (token === null) {
            throw new ApiError('unauthenticated', 'Sign in to DipCatch to track this page.', 401, ['sign_in']);
        }

        try {
            return await this.fetcher(`${this.baseUrl}/api/extension/v1/${path}`, {
                method,
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${token}`,
                    ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
                },
                body: body === undefined ? undefined : JSON.stringify(body),
                cache: 'no-store',
                signal: AbortSignal.timeout(TIMEOUT_MS),
            });
        } catch (error) {
            if (error instanceof DOMException && error.name === 'TimeoutError') {
                throw new ApiError('server_error', 'DipCatch took too long to answer.', 0);
            }

            // fetch rejects only when no answer came back at all.
            throw ApiError.offline();
        }
    }
}
