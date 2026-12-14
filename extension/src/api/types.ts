/**
 * The JSON shapes of `/api/extension/v1`.
 */

type MatchKind = 'tracked' | 'strong' | 'choose' | 'none';

export interface ProductSummary {
    id: string;
    title: string;
    image_url: string | null;
    currency: string;
    cheapest_price: string | null;
    shop_count: number;
    url: string;
    next_steps_url: string;
}

export interface PageSummary {
    shop: string | null;
    title: string | null;
    image_url: string | null;
    price: string | null;
    currency: string | null;
    variant_key: string | null;
}

export interface MatchSummary {
    kind: MatchKind;
    products: ProductSummary[];
}

export interface PagePreview {
    page: PageSummary | null;
    match: MatchSummary;
    draft: string | null;
}

export interface Variant {
    key: string;
    title: string | null;
    price: string | null;
}

export interface PackAmount {
    quantity: number;
    unit: string;
}

export interface ShopNotes {
    variant_picked: boolean;
    pack_size: { page: PackAmount | null; product: PackAmount | null } | null;
    doubts_same_product: boolean;
    tracked_elsewhere: string[];
}

export interface ShopPreview {
    page: PageSummary;
    product: ProductSummary;
    notes: ShopNotes;
    draft: string;
}

export interface Account {
    name: string;
    plan: string;
    product_count: number;
    max_products: number | null;
    pricing_url: string;
    add_product_url: string;
}

export interface TrackedPage {
    product_id: string;
    product_title: string | null;
    path: string;
    query: string;
    variant_key: string | null;
}

export interface TrackedOnHost {
    pages: TrackedPage[];
}

/** Codes from `App\Enums\ExtensionErrorCode`, plus two the client adds. */
export type ErrorCode =
    | 'unauthenticated'
    | 'verify_email'
    | 'missing_scope'
    | 'rate_limited'
    | 'invalid_input'
    | 'not_found'
    | 'invalid_url'
    | 'page_unreadable'
    | 'shop_refuses_reading'
    | 'shop_not_servable'
    | 'not_a_shop'
    | 'currency_mismatch'
    | 'not_listed'
    | 'choose_variant'
    | 'duplicate'
    | 'plan_limit'
    | 'draft_expired'
    | 'draft_spent'
    | 'draft_invalid'
    | 'offline'
    | 'server_error';

export interface ApiErrorBody {
    code: ErrorCode;
    message: string;
    actions: string[];
    details: Record<string, unknown>;
}
