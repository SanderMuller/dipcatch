/** The answers of `/api/mobile/v1`. The server owns the shapes: `App\Http\Mobile\MobilePresenter`. */

export type BillingKind =
    | 'free'
    | 'account_trial'
    | 'website'
    | 'play'
    | 'play_grace'
    | 'play_on_hold'
    | 'play_paused'
    | 'comped'
    | 'blocked';

export interface Billing {
    can_buy: boolean;
    product: string | null;
    base_plans: Record<string, string> | string[] | null;
    play_account_id: string | null;
    trial_days: number | null;
    manage_in_play: boolean;
    /** What Pro holds, whatever plan this account has. */
    pro: { products_max: number | null; check_hours: number; history_days: number };
    status: { kind: BillingKind; date: string | null; renews: boolean };
}

export interface PurchaseAnswer {
    /** `none`: known, and it gives nothing now. A refusal is an error. */
    result: 'pro' | 'pending' | 'none';
    message: string | null;
    billing: Billing;
}

export interface HistoryRange {
    key: string;
    label: string;
    available: boolean;
}

export interface Account {
    name: string;
    email: string;
    timezone: string | null;
    plan: 'free' | 'pro';
    store_alerts: boolean;
    limits: { products_used: number; products_max: number | null; shops_per_product: number | null };
    history_ranges: HistoryRange[];
    support_email: string | null;
    billing: Billing;
}

export interface AlertMessage {
    id: string;
    title: string;
    /** For a message that is not about a price. */
    body: string | null;
    price_text: string | null;
    /** One fact on each line. */
    detail_text: string | null;
    /** Null when there is no product, or when it was deleted. */
    product_id: string | null;
    image_url: string | null;
    unread: boolean;
    at: string | null;
}

export interface Alerts {
    unread_count: number;
    notifications: AlertMessage[];
}

/** One row of the product list. */
export interface ProductSummary {
    id: string;
    title: string;
    image_url: string | null;
    currency: string;
    price_text: string | null;
    price_note: string | null;
    best_shop: { id: string; name: string; host: string } | null;
    in_stock: boolean | null;
    drop_percent: number | null;
    below_regular_percent: number | null;
    shop_count: number;
    paused: boolean;
    on_shopping_list: boolean;
    has_target: boolean;
    updated_at: string | null;
}

export interface ProductShop {
    id: string;
    name: string;
    host: string;
    price_text: string | null;
    unit_price_text: string | null;
    pack_text: string | null;
    size_estimated: boolean;
    bundle_text: string | null;
    stock: 'in_stock' | 'out_of_stock' | 'unknown';
    is_best_value: boolean;
    is_lowest: boolean;
    kind: 'tracked' | 'reference';
    note: string | null;
    open_url: string;
    last_checked_at: string | null;
}

export interface AlertRule {
    text: string;
    is_target: boolean;
    note: string | null;
}

export interface AlertForm {
    kind: 'unit' | 'pack' | null;
    target: string | null;
    target_shop_id: string | null;
    unit: string | null;
    unit_label: string | null;
    pack_shops: { id: string; name: string; price_text: string }[];
}

export interface ProductDetail extends ProductSummary {
    shops: ProductShop[];
    alert: { rules: AlertRule[]; form: AlertForm };
}

export type AlertInput = { kind: 'unit'; value: string; unit: string } | { kind: 'pack'; value: string; shop_id: string };

export interface HistoryRow {
    at: string | null;
    price: number | null;
    price_text: string | null;
    unit_price: number | null;
    unit_price_text: string | null;
    shop: string | null;
    unit_shop: string | null;
    bundle_text: string | null;
    alerted: boolean;
}

export interface History {
    range: string;
    currency: string;
    unit: string | null;
    unit_label: string | null;
    rows: HistoryRow[];
}

export interface ListItem {
    product_id: string;
    title: string;
    image_url: string | null;
    price_text: string | null;
    price_note: string | null;
    crossed_off: boolean;
    /** Names this entry: a product that was removed and added again has another moment. */
    listed_at: string;
}

export interface ListGroup {
    /** Null for the products that no shop sells now. */
    shop: { name: string; host: string } | null;
    items: ListItem[];
}

export interface ShoppingList {
    open_count: number;
    crossed_off_count: number;
    groups: ListGroup[];
}

export interface SearchResult {
    source: string;
    title: string;
    shop: string;
    host: string;
    url: string;
    price_text: string | null;
    pack_text: string | null;
    image_url: string | null;
}

export interface SearchAnswer {
    results: SearchResult[];
    /** A shop did not answer, so a product missing here may still exist there. */
    incomplete: boolean;
}

/** The answers below have the shapes of the browser extension's API: `App\Http\Extension\ExtensionPresenter`. */
export interface FoundProduct {
    id: string;
    title: string;
    image_url: string | null;
    price_text: string | null;
    shop_count: number;
}

export interface Page {
    shop: string | null;
    title: string | null;
    image_url: string | null;
    price: string | null;
    price_text: string | null;
    variant_key: string | null;
}

export interface PagePreview {
    page: Page | null;
    match: { kind: 'tracked' | 'strong' | 'choose' | 'none'; products: FoundProduct[] };
    draft: string | null;
}

export interface Variant {
    key: string;
    title: string | null;
    price_text: string | null;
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
    page: Page;
    product: FoundProduct;
    notes: ShopNotes;
    draft: string;
}
