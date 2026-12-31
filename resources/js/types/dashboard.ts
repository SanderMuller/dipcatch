import type { OptionGroup } from '@/components/ui/Select';
import type { TitleWord } from './add-shop';
import type { AiPrompt, ProductCardData } from './product';
import type { ShopLink, ShopName } from './shop';

/** The shapes of the dashboard's presenters in `App\Http\Web`. */

export type ProductTile = {
    id: string;
    title: string;
    image: string | null;
};

export type ShoppingTrip = {
    shop: ShopName;
    hasStore: boolean;
    count: number;
    atAlert: number;
    onOffer: number;
    /** The first few; `count` has them all. */
    products: ProductTile[];
};

export type WorthALook = {
    key: string;
    kind: 'ending' | 'failing' | 'single';
    product: ProductTile;
    note: string;
};

export type DashboardOverview = {
    trips: ShoppingTrip[];
    atAlert: ProductCardData[];
    drops: Array<ProductCardData & { droppedAgo: string | null }>;
    recent: Array<ProductTile & { active: boolean; addedAgo: string | null; shopCount: number }>;
    /** The product to add a second shop to, for an account that never compared two. */
    addSecondShopTo: string | null;
    worthALook: WorthALook[];
};

export type TrackingIdeaState = 'open' | 'tracked' | 'done';

export type TrackingIdeaRow = {
    value: string;
    label: string;
    state: TrackingIdeaState;
};

export type TrackingIdeasData = {
    hidden: boolean;
    total: number;
    handled: number;
    groups: Array<{ label: string; ideas: TrackingIdeaRow[] }>;
    skipped: Array<{ value: string; label: string }>;
};

export type UncategorisedProduct = ProductTile & { suggested: string | null };

export type UncategorisedProductsData = {
    products: UncategorisedProduct[];
    hasMore: boolean;
    canSuggest: boolean;
    categoryGroups: OptionGroup[];
};

export type ShopMatch = {
    label: string;
    tone: 'sure' | 'likely' | 'unchecked';
};

export type SuggestedShop = {
    shop: ShopLink;
    title: string;
    price: string;
    priceSource: string;
    lead: string;
    match: ShopMatch | null;
    /** The shop's title and the product's, each with the words the other lacks marked. */
    words: TitleWord[];
    productWords: TitleWord[];
};

export type SuggestedProduct = ProductTile & {
    now: string | null;
    trackedAt: string[];
    shops: SuggestedShop[];
};

export type SuggestedShopsData = {
    aiChecked: boolean;
    products: SuggestedProduct[];
    offersPro: boolean;
    aiPrompt: AiPrompt | null;
};
