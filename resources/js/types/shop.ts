/** The shapes of `App\Http\Web\ShopPresenter` and `DealPresenter`. */

export type ShopName = {
    host: string;
    name: string;
    favicon: string;
};

export type ShopLink = ShopName & {
    href: string;
    rel: string;
};

/** Null for a shop kept as a link: no price was ever read there. */
export type ShopPrice = {
    text: string;
    regular: string | null;
};

export type UnitPrice = {
    kind: 'note' | 'warning' | 'figure';
    text: string;
    badge: { label: string; hint: string; test: string | null } | null;
};

export type PackLine = {
    text: string;
    estimated: boolean;
    aside: string | null;
    bundle: string | null;
};

export type PriceVerdict = {
    label: string;
    color: 'green' | 'zinc' | 'amber';
    icon: 'arrow-trending-down' | 'equals' | 'arrow-trending-up';
    range: string | null;
    lowestIn90Days: boolean;
};

export type ShopDeal = {
    upcoming: {
        terms: string | null;
        at: string;
        unitPrice: { text: string; estimated: boolean } | null;
        untilThen: string | null;
        period: string;
    } | null;
    bundle: { terms: string; regular: string | null } | null;
    deadline: string | null;
    source: { quote: string | null; deadline: string | null } | null;
    check: string | null;
};

export type Freshness = {
    state: 'never' | 'failing' | 'fresh';
    text: string;
    hint: string | null;
};

export type Stock = 'in' | 'out' | 'unknown';
