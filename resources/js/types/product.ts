import type { PackLine, PriceVerdict, ShopDeal, ShopLink, ShopName, ShopPrice, Stock } from './shop';

/** The shapes of `App\Http\Web\HeadlinePresenter`, `ProductPresenter` and `CardDetailsPresenter`. */

export type HeadlinePrice = {
    text: string;
    active: boolean;
    was: { text: string; struck: boolean; title: string | null } | null;
    drop: { percent: number; measured: string } | null;
};

export type CardShop = {
    shop: ShopLink;
    isBest: boolean;
    deadline: string | null;
    unitPrice: string | null;
    price: ShopPrice | null;
};

export type ProductCardData = {
    id: string;
    title: string;
    image: string | null;
    active: boolean;
    atTarget: boolean;
    onList: boolean;
    category: string | null;
    price: HeadlinePrice;
    verdict: PriceVerdict | null;
    unitLine: string | null;
    pack: PackLine | null;
    regularUnitPrice: string | null;
    deal: string | null;
    lowest: { text: string; deal: string | null } | null;
    shops: CardShop[];
    moreShops: number;
    /** Where the card does not compare shops: the one behind its price. */
    bestShop: { shop: ShopLink; deal: ShopDeal | null; deadline: string | null } | null;
};

export type CardDetails = {
    title: string;
    image: string | null;
    headline: string;
    drop: { percent: number; title: string; since: string; was: string | null; now: string | null; sentence: string | null } | null;
    deals: Array<{ shop: string; text: string }>;
    upcoming: Array<{ shop: string; text: string }>;
    shops: Array<ShopName & {
        isHeadline: boolean;
        isBestValue: boolean;
        stock: Stock;
        stockText: string;
        readAgo: string | null;
        linkOnly: boolean;
        unitPrice: string | null;
        pack: string;
    }>;
};

export type AiPrompt = {
    place: string;
    feature: string;
    heading: string;
    text: string;
    switchedOnText: string;
};
