import { api } from '../../api/client';
import { ApiError } from '../../api/errors';
import type { FoundProduct, Page, PagePreview, SearchAnswer, ShopNotes, ShopPreview, Variant } from '../../api/types';
import { queryClient } from '../../api/queryClient';
import { reportCrash } from '../../crash';
import { hostOf } from '../../links/shopLink';
import { createStore } from '../../store';
import { refreshProducts } from '../products/useProducts';

export type AddState =
    | { kind: 'start' }
    | { kind: 'working'; on: 'searching' | 'reading' | 'saving'; host: string | null }
    | { kind: 'results'; answer: SearchAnswer }
    | { kind: 'preview'; preview: PagePreview }
    | { kind: 'variant'; variants: Variant[]; productId: string | null }
    | { kind: 'pick' }
    | { kind: 'notes'; shop: ShopPreview; priceChanged: boolean }
    | { kind: 'saved'; productId: string }
    | { kind: 'error'; error: ApiError; productId: string | null; again: () => Promise<void> };

/** A preview goes stale: after a while, after it was used, or when it belongs to something else. */
const STALE_DRAFT = new Set(['draft_expired', 'draft_spent', 'draft_invalid']);

/**
 * The steps of adding one thing, apart from how they look: the same as
 * `TrackFlow` of the browser extension, with a search by name before them.
 *
 * Every step ends in a state with a way forward: a refusal becomes an `error`
 * state with the API's code and actions.
 */
export class AddFlow {
    readonly state = createStore<AddState>({ kind: 'start' });

    results: SearchAnswer | null = null;

    private url = '';

    private variantKey: string | null = null;

    /** The page as the user saw it, to tell whether the next read changed it. */
    private seen: Page | null = null;

    private readAgain = false;

    /** Whether a tap in a list chose the product: one step more, because that tap is no "add it". */
    private asks = false;

    /** The name the user typed, kept while the page is read again. */
    title: string | null = null;

    /** Where cancelling, or changing your mind about a product, leads back to. */
    private resting: AddState = { kind: 'start' };

    private reading: AbortController | null = null;

    /** With a product, every page is added to that product. */
    constructor(private readonly productId: string | null = null) {}

    search(text: string): Promise<void> {
        this.results = null;
        this.resting = { kind: 'start' };
        this.url = '';

        return this.read(
            'searching',
            async (signal) => {
                this.results = await api.search(text, signal);

                return { kind: 'results', answer: this.results };
            },
            null,
            () => this.search(text),
        );
    }

    /** A link that was typed, pasted, shared, or behind a result. */
    open(url: string): Promise<void> {
        this.url = url;
        this.variantKey = null;
        this.seen = null;
        this.readAgain = false;
        this.asks = false;
        this.title = null;

        return this.productId === null ? this.preview() : this.addTo(this.productId);
    }

    openLink(url: string): Promise<void> {
        this.results = null;
        this.resting = { kind: 'start' };

        return this.open(url);
    }

    preview(variantKey: string | null = this.variantKey): Promise<void> {
        this.variantKey = variantKey;

        return this.read(
            'reading',
            async (signal) => {
                const preview = await api.previewPage(this.url, variantKey, signal);
                this.seen = preview.page;

                return { kind: 'preview', preview };
            },
            null,
            () => this.preview(variantKey),
        );
    }

    trackAsNew(draft: string, title: string | null): Promise<void> {
        this.title = title;

        return this.save(() => api.storeProduct(draft, title), null, () => this.preview());
    }

    /** A tap on one of the user's products. Shows what would be added before it adds. */
    choose(productId: string): Promise<void> {
        this.asks = true;

        return this.addTo(productId);
    }

    /**
     * Reads the page again for the chosen product. Adds it at once when that
     * raises nothing and still shows what the user saw; else shows what there
     * is to know, and waits.
     */
    async addTo(productId: string, variantKey: string | null = this.variantKey): Promise<void> {
        this.variantKey = variantKey;
        const quiet: ShopPreview[] = [];
        const again = (): Promise<void> => this.addTo(productId, variantKey);

        await this.read(
            'reading',
            async (signal) => {
                const shop = await api.previewShop(productId, this.url, variantKey, signal);
                const priceChanged = this.seen !== null && (shop.page.price !== this.seen.price || shop.page.variant_key !== this.seen.variant_key);

                // Nobody saw the page yet when the product came first.
                if (!this.asks && this.seen !== null && !priceChanged && isQuiet(shop.notes)) {
                    if (!signal.aborted) {
                        quiet.push(shop);
                    }

                    return null;
                }

                this.seen = shop.page;

                return { kind: 'notes', shop, priceChanged };
            },
            productId,
            again,
        );

        if (quiet[0] !== undefined) {
            await this.confirm(productId, quiet[0].draft);
        }
    }

    confirm(productId: string, draft: string): Promise<void> {
        this.asks = false;

        return this.save(() => api.storeShop(productId, draft), productId, () => this.addTo(productId));
    }

    keepAsLink(productId: string): Promise<void> {
        return this.save(() => api.keepAsLink(productId, this.url), productId, () => this.keepAsLink(productId));
    }

    chooseVariant(key: string, productId: string | null): Promise<void> {
        return productId === null ? this.preview(key) : this.addTo(productId, key);
    }

    /** Lets the user pick one of their products for this page. `cancel()` leads back. */
    pickProduct(): void {
        this.resting = this.state.get();
        this.state.set({ kind: 'pick' });
    }

    /** Ends with a product that is there already. */
    finish(productId: string): void {
        this.state.set({ kind: 'saved', productId });
    }

    backToResults(): void {
        if (this.results !== null) {
            this.show({ kind: 'results', answer: this.results });
        }
    }

    /** The page that is being added, if there is one. */
    get page(): string | null {
        return this.url === '' || this.state.get().kind === 'saved' ? null : this.url;
    }

    /** Back to the last screen that waited for the user. A save goes on. */
    cancel(): void {
        this.reading?.abort();
        this.reading = null;
        this.state.set(this.resting);
    }

    private async read(
        on: 'searching' | 'reading',
        load: (signal: AbortSignal) => Promise<AddState | null>,
        productId: string | null,
        again: () => Promise<void>,
    ): Promise<void> {
        this.reading?.abort();
        const mine = new AbortController();
        this.reading = mine;
        this.state.set({ kind: 'working', on, host: on === 'reading' ? hostOf(this.url) : null });

        try {
            const next = await load(mine.signal);

            if (next !== null && this.reading === mine) {
                this.show(next);
            }
        } catch (error) {
            if (this.reading === mine) {
                await this.fail(error, productId, again);
            }
        }
    }

    private async save(store: () => Promise<FoundProduct>, productId: string | null, again: () => Promise<void>): Promise<void> {
        this.reading?.abort();
        const mine = new AbortController();
        this.reading = mine;
        this.state.set({ kind: 'working', on: 'saving', host: null });

        try {
            const { id } = await store();
            void queryClient.invalidateQueries({ queryKey: ['product', id] });
            void queryClient.invalidateQueries({ queryKey: ['history', id] });
            refreshProducts();

            if (this.reading === mine) {
                this.state.set({ kind: 'saved', productId: id });
            }
        } catch (error) {
            if (this.reading === mine) {
                await this.fail(error, productId, again);
            }
        }
    }

    private async fail(error: unknown, productId: string | null, again: () => Promise<void>): Promise<void> {
        if (!(error instanceof ApiError)) {
            reportCrash(error);
        }

        const refusal = error instanceof ApiError ? error : new ApiError('server_error', 'The app had a problem.', 0);

        if (STALE_DRAFT.has(refusal.code) && !this.readAgain) {
            this.readAgain = true;

            return again();
        }

        if (refusal.code === 'choose_variant' && Array.isArray(refusal.details.variants)) {
            this.show({ kind: 'variant', variants: refusal.details.variants as Variant[], productId });

            return;
        }

        this.show({ kind: 'error', error: refusal, productId, again });
    }

    private show(state: AddState): void {
        this.resting = state;
        this.state.set(state);
    }
}

function isQuiet(notes: ShopNotes): boolean {
    return !notes.variant_picked && notes.pack_size === null && !notes.doubts_same_product && notes.tracked_elsewhere.length === 0;
}
