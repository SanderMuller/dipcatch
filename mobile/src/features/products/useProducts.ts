import { useQuery } from '@tanstack/react-query';
import { api } from '../../api/client';
import { keptQuery } from '../../api/keptQuery';
import { queryClient } from '../../api/queryClient';
import type { ProductDetail, ProductSummary } from '../../api/types';
import { sessionNumber } from '../../auth/session';
import { readCache, removeCache, writeCache } from '../../db/cache';

const productsQuery = keptQuery('products', api.products);

export function useProducts() {
    return useQuery(productsQuery);
}

/** After anything that changes which products there are, or what the lists say about them, or the plan. */
export function refreshProducts(): void {
    void queryClient.invalidateQueries({ queryKey: ['products'] });
    void queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
    void queryClient.invalidateQueries({ queryKey: ['me'] });
}

/** The answer to a change is the newest there is: an older one on its way must not replace it. */
export async function keepProduct(product: ProductDetail, session: number): Promise<void> {
    const queryKey = ['product', product.id];
    await queryClient.cancelQueries({ queryKey });

    if (session !== sessionNumber()) {
        return;
    }

    queryClient.setQueryData(queryKey, product);
    writeCache(`product/${product.id}`, product);
    const { shops: _shops, alert: _alert, ...row } = product;
    changeList((products) => products.map((kept) => (kept.id === row.id ? row : kept)));
    void queryClient.invalidateQueries({ queryKey: ['history', product.id] });
    refreshProducts();
}

/** A product that no longer exists leaves the phone. */
export function forgetProduct(id: string): void {
    removeCache(`product/${id}`);
    changeList((products) => products.filter((product) => product.id !== id));
    refreshProducts();
}

/** The list on the phone, for when there is no connection to load it again. It keeps its age. */
function changeList(change: (products: ProductSummary[]) => ProductSummary[]): void {
    const kept = readCache<ProductSummary[]>('products');

    if (kept !== undefined) {
        writeCache('products', change(kept.data), kept.savedAt);
    }

    queryClient.setQueryData<ProductSummary[]>(['products'], (products) => products && change(products), {
        updatedAt: queryClient.getQueryState(['products'])?.dataUpdatedAt,
    });
}
