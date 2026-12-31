import type { AiPrompt } from './product';
import type { ShopLink, ShopName, Stock } from './shop';

/** The shapes of `App\Http\Web\ProbePresenter`, `ShopComparisonPresenter` and `ShopSuggestionsPresenter`. */

/** A word of a title, marked when the title beside it lacks it. */
export type TitleWord = {
    text: string;
    differs: boolean;
};

/** One of the things a page sells, as a radio button. */
export type VariantOption = {
    key: string;
    label: string;
    description: string;
};

/** What a page says, before anything is saved. */
export type ShopPreview = {
    shop: ShopName;
    /** Null when the address is not one to link to. */
    page: ShopLink | null;
    title: string;
    /** The page's own photo, to start the product's image field with. */
    imageUrl: string | null;
    images: string[];
    price: string;
    /** The single-item price, while a bundle price is the one above. */
    regularPrice: string | null;
    unitPrice: string | null;
    regularUnitPrice: string | null;
    /** `€21.99 for 800 pieces`; null without a price per unit, where `price` says it all. */
    packLine: string | null;
    size: string | null;
    stock: Stock;
    variantNote: string | null;
    bundleLabel: string | null;
    /** How the price was read, where that is not the usual way. */
    source: string | null;
    /** DipCatch chose the variant itself, from the product's pack size. */
    variantPicked: boolean;
    variantKey: string | null;
    /** The page beside the product it would join; null for a new product. */
    comparison: ShopComparison | null;
    /** For a new product: one of the account's products that is already on this page. */
    existingProduct: { id: string; title: string } | null;
};

export type ShopComparison = {
    pageTitle: TitleWord[];
    productTitle: TitleWord[];
    productImage: string | null;
    /** `Albert Heijn · 500 g` */
    productShops: string[];
    alreadyTracked: string | null;
    otherPack: string | null;
    doubtsSameProduct: boolean;
    barcodeShop: string | null;
    samePack: boolean;
    matchPercent: number | null;
    aiPrompt: AiPrompt | null;
    offersAiCheck: boolean;
};

export type ProbeError = {
    code: string;
    message: string;
    /** The shop no longer has the page, so DipCatch dropped the suggestion it came from. */
    gone: boolean;
    /** Whether asking for support for this shop makes sense. */
    offersRequest: boolean;
    /** The shops a pasted Klarna page lists. */
    leads: Array<{ shop: string; price: string; title: string }>;
    lookingUpLeads: boolean;
    /** Keeps the page as a link when sent to `app.products.shops.keep-link`; null where that makes no sense. */
    linkToken: string | null;
};

export type ProbeResult =
    | { state: 'preview'; draft: string; preview: ShopPreview; variants: VariantOption[] }
    | { state: 'error'; error: ProbeError }
    | { state: 'manual_selector'; message: string | null }
    | { state: 'variant_chooser'; variants: VariantOption[]; chosen: string | null };

export type ManualSelectors = {
    price: string;
    title: string;
    image: string;
    currency: string;
};

type Suggestion = {
    shop: ShopName;
    /** The page on the shop's site, as DipCatch checks it. */
    url: string;
    open: { href: string; rel: string };
    title: string;
    unitPrice: string | null;
};

/** A shop from the daily dataset or bol.com. */
export type CatalogueSuggestion = Suggestion & {
    chain: string;
    externalId: string;
    price: string;
    priceHint: string;
    /** False for a shop DipCatch cannot price yet: it can only be kept as a link. */
    trackable: boolean;
    checked: boolean;
    /** The shop's name for "Don’t suggest …", without the dataset's source note. */
    hideName: string;
};

/** A shop that web discovery found. */
export type WebSuggestion = Suggestion & {
    id: number;
    price: string | null;
    match: string;
    otherSize: string | null;
    viaKlarna: boolean;
};

export type ShopSuggestionsData = {
    catalogue: CatalogueSuggestion[];
    web: WebSuggestion[];
    /** False when the daily dataset is empty or stale, so an empty list is no answer. */
    catalogueUsable: boolean;
    discovery: {
        running: boolean;
        /** Tells one search from the next. */
        queuedAt: number | null;
        /** Null when it started longer ago than the list is polled for. */
        startedSecondsAgo: number | null;
    };
    polling: { fastEvery: number; fastFor: number; every: number; for: number };
    aiPrompt: AiPrompt | null;
};

/** A product beside the shop that is reviewed for it. */
export type ReviewProduct = {
    id: string;
    title: string;
    image: string | null;
    size: string | null;
    cheapest: string | null;
    currency: string;
    shops: Array<{ id: string; shop: ShopName; size: string | null; price: string | null }>;
};

/** One dashboard suggestion to review. */
export type ReviewItem = {
    productId: string;
    host: string;
    shop: ShopName;
    url: string;
    findingId: number | null;
    chain: string | null;
    externalId: string | null;
};
