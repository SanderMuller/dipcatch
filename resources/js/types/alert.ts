import type { AiPrompt } from './generated';

/** The shapes of `App\Http\Web\AlertFormPresenter` and `AlertSuggestionPresenter`. */

/** One pack a shop sells, with its price now. */
export type PackChoice = {
    shopId: string;
    host: string;
    shop: string;
    pack: string;
    /** How many units the pack holds: 1.5 for a 1.5 l bottle compared per litre. */
    perPack: number;
    price: number | null;
    unitPrice: number | null;
    /** The size the owner stated for this shop, as text and as the fields take it. */
    ownerSize: string | null;
    ownerAmount: string | null;
    ownerUnit: string | null;
    /** The shop's own size, once it states one that overrides the owner's. */
    shopSays: string | null;
};

export type SuggestedAlert = {
    /** The AI still has to be asked; the page does that once. */
    checking: boolean;
    /** Stands for the product as it was; null for an account without the AI check. */
    fingerprint: string | null;
    unitTarget: string | null;
    /** The same target, sealed: saving with it tells that the suggestion was kept. */
    sealed: string | null;
    depth: number;
    promotion: string | null;
    insight: string | null;
    detail: string;
    /** Why there is no target to suggest. */
    reason: string;
};

export type AlertFormData = {
    productId: string;
    /** What the server gets back with a save; see `App\Http\Web\AlertFormState`. */
    state: string;
    /** The comparison unit, or `pack` while no shop can win per unit. */
    unit: string | null;
    /** `per litre`, or `per pack`. */
    comparesIn: string;
    target: string | null;
    packShopId: string | null;
    currency: string;
    unitWord: string;
    /** Millilitres or grams in one item, where every price per unit reads per item. */
    itemSize: number | null;
    /** The best value first. Empty while no shop can win per unit. */
    packs: PackChoice[];
    pinnablePacks: PackChoice[];
    /** Sizes the owner stated in another unit than the product compares in. */
    strandedSizes: Array<{ shopId: string; shop: string; size: string }>;
    sizeUnit: string;
    history: { lowest: number } | null;
    /** `Now €7.24 /l at Albert Heijn.` */
    today: string | null;
    suspended: { notice: string; removal: string } | null;
    suggestion: SuggestedAlert | null;
    aiPrompt: AiPrompt | null;
    proTeaser: boolean;
};
