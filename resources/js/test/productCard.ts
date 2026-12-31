import type { CardShop, ProductCard as ProductCardData } from '@/types/generated';

/** One shop on a product card, by its host. */
export function cardShop(host: string, changes: Partial<CardShop> = {}): CardShop {
    return {
        shop: { host, name: host, favicon: `/${host}.png`, href: `https://${host}/p/1`, rel: 'noopener noreferrer' },
        isBest: false,
        deadline: null,
        unitPrice: null,
        price: { text: '€2.49', regular: null },
        ...changes,
    };
}

/** A tracked product with a price and nothing else to say. */
export function productCard(title: string, changes: Partial<ProductCardData> = {}): ProductCardData {
    return {
        id: title.toLowerCase().replaceAll(' ', '-'),
        title,
        image: null,
        active: true,
        atTarget: false,
        onList: false,
        category: null,
        price: { text: '€2.49', active: true, was: null, drop: null },
        verdict: null,
        unitLine: null,
        pack: null,
        regularUnitPrice: null,
        deal: null,
        lowest: null,
        shops: [],
        moreShops: 0,
        bestShop: null,
        ...changes,
    };
}
