import type { CatalogueSuggestion, ProbeResult, ReviewItem, ReviewProduct, ShopComparison, ShopPreview, ShopSuggestionsData, WebSuggestion } from '@/types/add-shop';
import type { ShopName } from '@/types/generated';

export function shopNamed(name: string, host = `${name.toLowerCase()}.example`): ShopName {
    return { name, host, favicon: `https://icons.example/${host}` };
}

export function comparisonWith(change: Partial<ShopComparison> = {}): ShopComparison {
    return {
        pageTitle: [{ text: 'Coffee', differs: false }, { text: 'dark', differs: true }],
        productTitle: [{ text: 'Coffee', differs: false }],
        productImage: null,
        productShops: ['Beanstore · 500 g'],
        alreadyTracked: null,
        otherPack: null,
        doubtsSameProduct: false,
        barcodeShop: null,
        samePack: false,
        matchPercent: null,
        aiPrompt: null,
        offersAiCheck: false,
        ...change,
    };
}

export function previewWith(change: Partial<ShopPreview> = {}): ShopPreview {
    return {
        shop: shopNamed('Example'),
        page: { ...shopNamed('Example'), href: 'https://example.example/p/1', rel: 'noopener noreferrer' },
        title: 'Coffee dark',
        imageUrl: null,
        images: [],
        price: '€5.00',
        regularPrice: null,
        unitPrice: null,
        regularUnitPrice: null,
        packLine: null,
        size: null,
        stock: 'in',
        variantNote: null,
        bundleLabel: null,
        source: null,
        variantPicked: false,
        variantKey: null,
        comparison: comparisonWith(),
        existingProduct: null,
        ...change,
    };
}

export function previewResult(change: Partial<ShopPreview> = {}, draft = 'draft-1'): ProbeResult {
    return { state: 'preview', draft, preview: previewWith(change), variants: [] };
}

export function errorResult(message: string, linkToken: string | null = null): ProbeResult {
    return { state: 'error', error: { code: 'blocked', message, gone: false, offersRequest: false, leads: [], lookingUpLeads: false, linkToken } };
}

/** The shop no longer has the page. */
export function goneResult(): ProbeResult {
    return { state: 'error', error: { code: 'http_error', message: 'The shop no longer has this page.', gone: true, offersRequest: false, leads: [], lookingUpLeads: false, linkToken: 'link-1' } };
}

export function catalogueRow(name: string, change: Partial<CatalogueSuggestion> = {}): CatalogueSuggestion {
    const url = `https://${name.toLowerCase()}.example/p/1`;

    return {
        shop: shopNamed(name),
        url,
        open: { href: url, rel: 'noopener noreferrer' },
        title: 'Coffee 500 g',
        unitPrice: '€10.00 /kg',
        chain: name.toLowerCase(),
        externalId: '1',
        price: 'dataset price €5.00 for 500 g',
        priceHint: 'Regular price from the daily dataset',
        trackable: true,
        checked: false,
        hideName: name,
        ...change,
    };
}

export function webRow(id: number, name: string): WebSuggestion {
    const url = `https://${name.toLowerCase()}.example/p/1`;

    return {
        id,
        shop: shopNamed(name),
        url,
        open: { href: url, rel: 'noopener noreferrer' },
        title: 'Coffee 500 g',
        unitPrice: null,
        price: '€5.00 when checked on 30 Sep',
        match: 'same product, checked by AI',
        otherSize: null,
        viaKlarna: false,
    };
}

export function suggestionsWith(change: Partial<ShopSuggestionsData> = {}): ShopSuggestionsData {
    return {
        catalogue: [],
        web: [],
        catalogueUsable: true,
        discovery: { running: false, queuedAt: null, startedSecondsAgo: null },
        polling: { fastEvery: 3, fastFor: 60, every: 15, for: 300 },
        aiPrompt: null,
        ...change,
    };
}

export function reviewItem(productId: string, name: string, change: Partial<ReviewItem> = {}): ReviewItem {
    return { productId, host: `${name.toLowerCase()}.example`, shop: shopNamed(name), url: `https://${name.toLowerCase()}.example/p/1`, findingId: null, chain: name.toLowerCase(), externalId: '1', ...change };
}

export function reviewProduct(id: string): ReviewProduct {
    return { id, title: `Product ${id}`, image: null, size: '500 g', cheapest: '€4.00 at Beanstore', currency: 'EUR', shops: [{ id: '1', shop: shopNamed('Beanstore'), size: '500 g', price: '€4.00' }] };
}
