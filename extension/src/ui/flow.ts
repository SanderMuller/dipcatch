import { comparableHost } from '../settings/store';
import { ApiError } from '../api/errors';
import type { Account, PagePreview, PageSummary, ProductSummary, ShopNotes, ShopPreview, Variant } from '../api/types';
import type { MessageMap, MessageType } from '../shared/messages';

export type FlowState =
    | { kind: 'loading'; shop: string | null }
    | { kind: 'signedOut'; failed: boolean }
    | { kind: 'preview'; preview: PagePreview }
    | { kind: 'variant'; variants: Variant[]; productId: string | null }
    | { kind: 'notes'; shop: ShopPreview; priceChanged: boolean }
    | { kind: 'saved'; product: ProductSummary }
    | { kind: 'error'; error: ApiError; productId: string | null };

export type Sender = <T extends MessageType>(type: T, payload: MessageMap[T]['request']) => Promise<MessageMap[T]['response']>;

const DRAFT_CODES = new Set(['draft_expired', 'draft_spent', 'draft_invalid']);

/**
 * The popup's steps for one page, apart from how they look.
 *
 * Every step ends in a state with a way forward: a refusal becomes an
 * `error` state carrying the API's code and actions, never a silent stop.
 */
export class TrackFlow {
    state: FlowState;

    account: Account | null = null;

    /** The page the last page preview showed, to tell whether the shop preview changed it. */
    private previewedPage: PageSummary | null = null;

    /** Only the latest page read may change the state. */
    private reads = 0;

    private variantKey: string | null = null;

    private retriedDraft = false;

    constructor(
        private readonly url: string,
        private readonly sendMessage: Sender,
        private readonly onChange: (state: FlowState) => void = () => undefined,
    ) {
        this.state = { kind: 'loading', shop: TrackFlow.hostOf(url) };
    }

    /**
     * The page read starts at once. The account only fills a few error
     * screens, so it loads beside the read rather than before it; signed out,
     * the read comes back `unauthenticated` without a network call.
     */
    async start(): Promise<void> {
        void this.sendMessage('auth:status', {}).then((status) => {
            this.account = status.account;

            // The server refused the session: a stored answer must not stay
            // on screen, and a read still on its way must not replace this.
            if (!status.signedIn && this.state.kind !== 'signedOut') {
                this.reads++;
                this.set({ kind: 'signedOut', failed: false });

                return;
            }

            if (this.state.kind === 'error') {
                this.set({ ...this.state });
            }
        }).catch(() => undefined);

        await this.preview();
    }

    async signIn(): Promise<void> {
        try {
            const result = await this.sendMessage('auth:signIn', {});
            this.account = result.account;
        } catch {
            this.set({ kind: 'signedOut', failed: true });

            return;
        }

        await this.preview();
    }

    async preview(variantKey: string | null = this.variantKey, fresh = false): Promise<void> {
        const read = ++this.reads;
        this.variantKey = variantKey;
        this.set({ kind: 'loading', shop: TrackFlow.hostOf(this.url) });

        try {
            const preview = await this.sendMessage('api:previewPage', { url: this.url, variantKey, fresh });

            if (read === this.reads) {
                this.previewedPage = preview.page;
                this.set({ kind: 'preview', preview });
            }
        } catch (error) {
            if (read === this.reads) {
                await this.fail(error, null, () => this.preview(variantKey, true));
            }
        }
    }

    retryPreview(): Promise<void> {
        return this.preview(this.variantKey, true);
    }

    async trackAsNew(draft: string, title: string | null): Promise<void> {
        this.set({ kind: 'loading', shop: TrackFlow.hostOf(this.url) });

        try {
            const product = await this.sendMessage('api:storeProduct', { draft, title, host: TrackFlow.hostOf(this.url) });
            this.set({ kind: 'saved', product });
        } catch (error) {
            await this.fail(error, null, () => this.retryPreview());
        }
    }

    /**
     * Read the page again for the chosen product. Add it at once when that
     * read raises nothing and still shows what the user saw; otherwise show
     * what changed and wait.
     */
    async addTo(productId: string, variantKey: string | null = this.variantKey): Promise<void> {
        // Retries and a draft read again keep the variant the user chose.
        this.variantKey = variantKey;
        this.set({ kind: 'loading', shop: TrackFlow.hostOf(this.url) });

        try {
            const shop = await this.sendMessage('api:previewShop', { productId, url: this.url, variantKey });
            const priceChanged = this.previewedPage !== null && (shop.page.price !== this.previewedPage.price || shop.page.variant_key !== this.previewedPage.variant_key);

            if (!priceChanged && TrackFlow.isQuiet(shop.notes)) {
                await this.confirmShop(productId, shop.draft);

                return;
            }

            this.set({ kind: 'notes', shop, priceChanged });
        } catch (error) {
            await this.fail(error, productId, () => this.addTo(productId, variantKey));
        }
    }

    async confirmShop(productId: string, draft: string): Promise<void> {
        this.set({ kind: 'loading', shop: TrackFlow.hostOf(this.url) });

        try {
            const product = await this.sendMessage('api:storeShop', { productId, draft, host: TrackFlow.hostOf(this.url) });
            this.set({ kind: 'saved', product });
        } catch (error) {
            await this.fail(error, productId, () => this.addTo(productId));
        }
    }

    async keepAsLink(productId: string): Promise<void> {
        this.set({ kind: 'loading', shop: TrackFlow.hostOf(this.url) });

        try {
            const product = await this.sendMessage('api:keepAsLink', { productId, url: this.url, host: TrackFlow.hostOf(this.url) });
            this.set({ kind: 'saved', product });
        } catch (error) {
            await this.fail(error, productId, () => this.keepAsLink(productId));
        }
    }

    chooseVariant(variantKey: string, productId: string | null): Promise<void> {
        return productId === null ? this.preview(variantKey) : this.addTo(productId, variantKey);
    }

    static isQuiet(notes: ShopNotes): boolean {
        return !notes.variant_picked
            && notes.pack_size === null
            && !notes.doubts_same_product
            && notes.tracked_elsewhere.length === 0;
    }

    static hostOf(url: string): string | null {
        try {
            return comparableHost(new URL(url).hostname);
        } catch {
            return null;
        }
    }

    private async fail(error: unknown, productId: string | null, again: () => Promise<void>): Promise<void> {
        const apiError = error instanceof ApiError ? error : new ApiError('server_error', 'DipCatch had a problem. Try again later.', 0);

        if (apiError.code === 'unauthenticated' || apiError.code === 'missing_scope') {
            this.set({ kind: 'signedOut', failed: false });

            return;
        }

        // A preview that went stale is read again once, without asking.
        if (DRAFT_CODES.has(apiError.code) && !this.retriedDraft) {
            this.retriedDraft = true;
            await again();

            return;
        }

        if (apiError.code === 'choose_variant') {
            this.set({ kind: 'variant', variants: apiError.variants(), productId });

            return;
        }

        this.set({ kind: 'error', error: apiError, productId });
    }

    private set(state: FlowState): void {
        this.state = state;
        this.onChange(state);
    }
}
