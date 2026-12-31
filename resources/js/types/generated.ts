export type AiFeature = {
readonly value: string,
readonly label: string,
readonly does: string[],
};
export type AiPrompt = {
readonly place: string,
readonly feature: string,
readonly heading: string,
readonly text: string,
readonly switchedOnText: string,
};
export type AlertItem = {
readonly id: string,
readonly unread: boolean,
readonly ago: string | null,
readonly hasProduct: boolean,
readonly image: string | null,
readonly title: string,
readonly body: string | null,
readonly url: string | null,
readonly host: string | null,
readonly price: string | null,
readonly pack: string | null,
readonly unitFigure: string | null,
readonly leadsWithUnit: boolean,
readonly change: string | null,
readonly target: string | null,
readonly betterValue: string | null,
readonly bundleLabel: string | null,
readonly regularPrice: string | null,
readonly alsoCheck: string | null,
};
export type AuthUser = {
readonly name: string,
readonly email: string,
readonly initials: string,
readonly isAdmin: boolean,
readonly isPro: boolean,
readonly canUpgrade: boolean,
readonly needsTimezone: boolean,
};
export type Bell = {
readonly unreadCount: number,
readonly items: AlertItem[],
};
export type CardDetails = {
readonly title: string,
readonly image: string | null,
readonly headline: string,
readonly drop: {
percent: number,
title: string,
since: string,
was: string | null,
now: string | null,
sentence: string | null,
} | null,
readonly deals: {
shop: string,
text: string,
}[],
readonly upcoming: {
shop: string,
text: string,
}[],
readonly shops: CardDetailsShop[],
};
export type CardDetailsShop = {
readonly host: string,
readonly name: string,
readonly favicon: string,
readonly isHeadline: boolean,
readonly isBestValue: boolean,
readonly stock: Stock,
readonly stockText: string,
readonly readAgo: string | null,
readonly linkOnly: boolean,
readonly unitPrice: string | null,
readonly pack: string,
};
export type CardShop = {
readonly shop: ShopLink,
readonly isBest: boolean,
readonly deadline: string | null,
readonly unitPrice: string | null,
readonly price: ShopPrice | null,
};
export type Freshness = {
readonly state: FreshnessState,
readonly text: string,
readonly hint: string | null,
};
export type FreshnessState = 'never' | 'failing' | 'fresh';
export type HeadlinePrice = {
readonly text: string,
readonly active: boolean,
readonly was: {
text: string,
struck: boolean,
title: string | null,
} | null,
readonly drop: {
percent: number,
measured: string,
} | null,
};
export type ListMenuItem = {
readonly id: string,
readonly title: string,
readonly image: string | null,
readonly detail: string,
readonly listedAt: number,
};
export type PackLine = {
readonly text: string,
readonly estimated: boolean,
readonly aside: string | null,
readonly bundle: string | null,
};
export type PriceVerdict = {
readonly label: string,
readonly color: VerdictColor,
readonly icon: VerdictIcon,
readonly range: string | null,
readonly lowestIn90Days: boolean,
};
export type ProPitch = {
readonly canBuy: boolean,
readonly offersTrial: boolean,
readonly buttonLabel: string,
};
export type ProductCard = {
readonly id: string,
readonly title: string,
readonly image: string | null,
readonly active: boolean,
readonly atTarget: boolean,
readonly onList: boolean,
readonly category: string | null,
readonly price: HeadlinePrice,
readonly verdict: PriceVerdict | null,
readonly unitLine: string | null,
readonly pack: PackLine | null,
readonly regularUnitPrice: string | null,
readonly deal: string | null,
readonly lowest: {
text: string,
deal: string | null,
} | null,
readonly shops: CardShop[],
readonly moreShops: number,
readonly bestShop: {
shop: ShopLink,
deal: ShopDeal | null,
deadline: string | null,
} | null,
};
export type ShopDeal = {
readonly upcoming: {
terms: string | null,
at: string,
unitPrice: {
text: string,
estimated: boolean,
} | null,
untilThen: string | null,
period: string,
} | null,
readonly bundle: {
terms: string,
regular: string | null,
} | null,
readonly deadline: string | null,
readonly source: {
quote: string | null,
deadline: string | null,
} | null,
readonly check: string | null,
};
export type ShopLink = {
readonly host: string,
readonly name: string,
readonly favicon: string,
readonly href: string,
readonly rel: string,
};
export type ShopName = {
readonly host: string,
readonly name: string,
readonly favicon: string,
};
export type ShopPrice = {
readonly text: string,
readonly regular: string | null,
};
export type ShoppingMenu = {
readonly listedCount: number,
readonly openCount: number,
readonly crossedIds: string[],
readonly items: ListMenuItem[],
};
export type Stock = 'in' | 'out' | 'unknown';
export type UnitPrice = {
readonly kind: UnitPriceKind,
readonly text: string,
readonly badge: {
label: string,
hint: string,
test: string | null,
} | null,
};
export type UnitPriceKind = 'note' | 'warning' | 'figure';
export type VerdictColor = 'green' | 'zinc' | 'amber';
export type VerdictIcon = 'arrow-trending-down' | 'equals' | 'arrow-trending-up';
