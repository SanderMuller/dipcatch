import type { ProductSummary } from '../../api/types';

export type Sort = 'drop' | 'newest' | 'name';

/** Letters without their accents, so "andrelon" finds "Andrélon". As the website searches. */
function fold(text: string): string {
    return text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}

const byName = (a: ProductSummary, b: ProductSummary): number => fold(a.title).localeCompare(fold(b.title));

/** The ids are UUIDv7, which start with the time. */
const byNewest = (a: ProductSummary, b: ProductSummary): number => (a.id < b.id ? 1 : -1);

const ORDERS: Record<Sort, (a: ProductSummary, b: ProductSummary) => number> = {
    drop: (a, b) => (b.drop_percent ?? 0) - (a.drop_percent ?? 0) || byNewest(a, b),
    newest: byNewest,
    name: (a, b) => byName(a, b) || byNewest(a, b),
};

export function listProducts(products: ProductSummary[], search: string, sort: Sort): ProductSummary[] {
    const text = fold(search.trim());

    return products.filter((product) => fold(product.title).includes(text)).sort(ORDERS[sort]);
}
