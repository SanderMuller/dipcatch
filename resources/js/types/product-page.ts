import type { AcceptedSuggestion } from '@/components/shop/ShopSuggestions';
import type { ShopSuggestionsData } from './add-shop';
import type { AiPrompt } from './product';
import type { Freshness, PackLine, PriceVerdict, ShopDeal, ShopLink, ShopPrice, Stock, UnitPrice } from './shop';

/** The shapes of `App\Http\Web\ProductPagePresenter`, `ProductShopsPresenter` and `PriceHistoryPresenter`. */

export type PageProduct = {
    id: string;
    title: string;
    image: string | null;
    currency: string;
    active: boolean;
    onList: boolean;
    shopCount: number;
    category: { value: string; label: string } | null;
    /** Sorted after the response, in a few seconds. */
    categorising: boolean;
    suggestedCategory: string | null;
    headline: Headline;
};

export type Headline = {
    /** Whether the price per kilo, litre or piece leads instead of the pack price. */
    perUnit: boolean;
    price: ShopPrice | null;
    /** The pack behind a per-unit figure. */
    pack: PackLine | null;
    /** Under a pack price, what it comes to per kilo, litre or piece. */
    unitLine: string | null;
    shop: ShopLink | null;
    deal: ShopDeal | null;
    lowest: { line: string; shop: ShopLink; costsMore: string | null } | null;
    change: { kind: 'drop' | 'below-regular'; label: string | null; percent: number } | null;
};

export type Sharing = {
    url: string | null;
    canShare: boolean;
};

export type Alerts = {
    rule: string;
    note: string | null;
    others: Array<{ text: string; pack: string | null }>;
    confirmingDrop: boolean;
    recheckHint: string | null;
};

export type ShopRow = {
    id: string;
    shop: ShopLink;
    url: string;
    notes: string | null;
    reportUrl: string;
    perUnit: boolean;
    packSize: string | null;
    price: ShopPrice | null;
    unitPrice: UnitPrice | null;
    pack: { line: PackLine; price: string; hint: string } | null;
    isBestValue: boolean;
    asksPackSize: boolean;
    verdict: PriceVerdict | null;
    deal: ShopDeal | null;
    conditional: string | null;
    stock: Stock;
    stockText: string;
    freshness: Freshness;
    /** What the pack size fields open with; null when the page states a size itself. */
    ownSize: { amount: string; unit: string } | null;
};

export type ShopComparison = {
    subheading: string;
    priceLabel: string;
    unitPriceHint: string | null;
    rows: ShopRow[];
    canAdd: boolean;
    limit: number | null;
    gtinWarning: string | null;
    sizeInDoubt: boolean;
    packUnits: Record<string, string>;
};

/** One reading. A price without a value is a gap in the line. */
export type HistoryRow = {
    date: string;
    price: number | null;
    unit?: number | null;
    notified?: number;
    notifiedUnit?: number;
    now?: number;
    nowUnit?: number;
    bundle?: string;
    shop?: string;
    unitShop?: string;
};

export type ChartField = 'price' | 'unit';

export type HistoryLine = {
    decimals: number;
    ticks: number[];
    now: { text: string; dropToday: number | null } | null;
    notified: string | null;
};

export type PriceHistory = {
    range: string;
    ranges: Array<{ value: string; label: string; short: string }>;
    notice: string | null;
    currency: string;
    /** "per kilo"; null without a per-unit line. */
    perUnit: string | null;
    /** The line the chart opens on. */
    basis: ChartField;
    hasNotified: boolean;
    rows: HistoryRow[];
    lines: { price: HistoryLine; unit: HistoryLine | null };
    changes: 'list' | 'offer' | null;
};

export type PriceChange = {
    at: string;
    when: string;
    from: string | null;
    to: string;
    percent: number | null;
    shop: string | null;
    action: { text: string; icon: 'shield-check' | 'bell' | 'check-circle' | 'archive-box-x-mark' | 'clock'; caught: boolean } | null;
};

export type ProductPageProps = {
    product: PageProduct;
    sharing: Sharing;
    alerts: Alerts;
    shops: ShopComparison;
    history: PriceHistory;
    addShop: { open: boolean; start: AcceptedSuggestion | null };
    /** Null at the plan's shop limit. */
    shopSuggestions?: ShopSuggestionsData | null;
    packSizePrompt?: AiPrompt | null;
};
