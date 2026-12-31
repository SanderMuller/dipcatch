import type { Alerts, HistoryLine, PageProduct, PriceHistory, ProductPageProps, ShopComparison, ShopRow } from '@/types/product-page';
import type { ShopLink } from '@/types/generated';
import { shopNamed } from './addShop';

export function shopLink(name: string): ShopLink {
    const shop = shopNamed(name);

    return { ...shop, href: `https://${shop.host}/p/1`, rel: 'noopener noreferrer' };
}

export function shopRow(name: string, change: Partial<ShopRow> = {}): ShopRow {
    return {
        id: name.toLowerCase(),
        shop: shopLink(name),
        url: `https://${name.toLowerCase()}.example/p/1`,
        notes: null,
        reportUrl: `/app/support?shop=${name.toLowerCase()}`,
        perUnit: false,
        packSize: '500 g',
        price: { text: '€5.00', regular: null },
        unitPrice: null,
        pack: null,
        isBestValue: false,
        asksPackSize: false,
        verdict: null,
        deal: null,
        conditional: null,
        stock: 'in',
        stockText: 'In stock',
        freshness: { state: 'fresh', text: '2 hours ago', hint: null },
        ownSize: null,
        ...change,
    };
}

export function perUnitRow(name: string, change: Partial<ShopRow> = {}): ShopRow {
    return shopRow(name, {
        perUnit: true,
        unitPrice: { kind: 'figure', text: '€10.00 /kg', badge: null },
        pack: { line: { text: '€5.00 for 500 g', estimated: false, aside: null, bundle: null }, price: '€5.00', hint: 'Pack price: what the shop charges for 500 g.' },
        ...change,
    });
}

export function shopsWith(rows: ShopRow[], change: Partial<ShopComparison> = {}): ShopComparison {
    return {
        subheading: 'Sorted by price.',
        priceLabel: 'Price',
        unitPriceHint: null,
        rows,
        canAdd: true,
        limit: 4,
        gtinWarning: null,
        sizeInDoubt: false,
        packUnits: { g: 'g', kg: 'kg', piece: 'pieces' },
        ...change,
    };
}

export function productWith(change: Partial<PageProduct> = {}): PageProduct {
    return {
        id: 'p1',
        title: 'Coffee beans',
        image: null,
        currency: 'EUR',
        active: true,
        onList: false,
        shopCount: 2,
        category: null,
        categorising: false,
        suggestedCategory: null,
        headline: { perUnit: false, price: { text: '€5.00', regular: null }, pack: null, unitLine: null, shop: shopLink('Beanstore'), deal: null, lowest: null, change: null },
        ...change,
    };
}

export function alertsWith(change: Partial<Alerts> = {}): Alerts {
    return { rule: '15% drop (default)', note: null, others: [], confirmingDrop: false, recheckHint: null, ...change };
}

export function lineWith(change: Partial<HistoryLine> = {}): HistoryLine {
    return { decimals: 2, ticks: [0, 5, 10], now: { text: '€5.00', dropToday: null }, notified: null, ...change };
}

export function historyWith(change: Partial<PriceHistory> = {}): PriceHistory {
    return {
        range: '90',
        ranges: [{ value: '30', label: 'Last 30 days', short: '1M' }, { value: '90', label: 'Last 90 days', short: '3M' }],
        notice: null,
        currency: 'EUR',
        perUnit: null,
        basis: 'price',
        hasNotified: false,
        rows: [
            { date: '2026-12-01T12:00:00Z', price: 10, shop: 'beanstore.example' },
            { date: '2026-12-10T12:00:00Z', price: 5, shop: 'roaster.example' },
            { date: '2026-12-20T12:00:00Z', price: 5, now: 5, shop: 'roaster.example' },
        ],
        lines: { price: lineWith(), unit: null },
        changes: null,
        ...change,
    };
}

export function pageWith(change: Partial<ProductPageProps> = {}): ProductPageProps {
    return {
        product: productWith(),
        sharing: { url: null, canShare: true },
        alerts: alertsWith(),
        shops: shopsWith([shopRow('Beanstore'), shopRow('Roaster')]),
        history: historyWith(),
        addShop: { open: false, start: null },
        ...change,
    };
}
