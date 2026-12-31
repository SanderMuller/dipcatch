import type { AlertFormData, PackChoice, SuggestedAlert } from '@/types/alert';

/** A pack of `grams` grams, of a product that compares per kilo. */
export function packOf(shop: string, grams: number, price: number, change: Partial<PackChoice> = {}): PackChoice {
    const perPack = grams / 1000;

    return {
        shopId: shop.toLowerCase(),
        host: `${shop.toLowerCase()}.example`,
        shop,
        pack: `${grams} g`,
        perPack,
        price,
        unitPrice: price / perPack,
        ownerSize: null,
        ownerAmount: null,
        ownerUnit: null,
        shopSays: null,
        ...change,
    };
}

/** The best value first: €10.00 a kilo at Bigshop, €12.00 a kilo at Smallshop. */
export function alertWith(change: Partial<AlertFormData> = {}): AlertFormData {
    return {
        productId: 'p1',
        state: 'sealed-state',
        unit: 'g',
        comparesIn: 'per kilo',
        target: null,
        packShopId: null,
        currency: 'EUR',
        unitWord: 'kilo',
        itemSize: null,
        packs: [packOf('Bigshop', 1000, 10), packOf('Smallshop', 250, 3)],
        pinnablePacks: [],
        strandedSizes: [],
        sizeUnit: 'g',
        history: null,
        today: null,
        suspended: null,
        suggestion: null,
        aiPrompt: null,
        proTeaser: false,
        ...change,
    };
}

export function suggestionWith(change: Partial<SuggestedAlert> = {}): SuggestedAlert {
    return {
        checking: false,
        fingerprint: null,
        unitTarget: '8',
        sealed: 'sealed-suggestion',
        depth: 20,
        promotion: null,
        insight: 'Pet food often goes about 20% off.',
        detail: 'The normal price is €10.00 /kg.',
        reason: '',
        ...change,
    };
}
