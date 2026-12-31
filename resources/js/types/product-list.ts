import type { ProductCardData } from './product';
import type { ShopName } from './shop';

/** The shapes of `App\Http\Web\ProductListPresenter` and `App\Support\ProductList\ProductListFilter`. */

export type ProductStatus = 'all' | 'active' | 'paused';

export type ProductSort = 'biggest_drop' | 'created_at' | 'title' | 'cheapest_price';

export type ProductFilters = {
    search: string;
    status: ProductStatus;
    /** A department, a category, `none` for products without one, or empty for all. */
    category: string;
    /** A shop host, or empty for all. */
    shop: string;
    discounted: boolean;
    /** Only what the chosen shop is the best buy for. */
    bestBuy: boolean;
    onList: boolean;
    sort: ProductSort;
};

export type CategoryGroup = {
    value: string;
    label: string;
    allLabel: string;
    categories: Array<{ value: string; label: string }>;
};

export type SearchSuggestion = {
    kind: 'shop' | 'category';
    key: string;
    label: string;
    favicon: string | null;
};

export type PageOfResults = {
    page: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
};

export type ProductPage = {
    cards: Array<ProductCardData & { divider: { key: string; label: string } | null }>;
    emptyMessage: string | null;
    pagination: PageOfResults;
};

/** What the list can be narrowed to. */
export type FilterChoices = {
    categoryGroups: CategoryGroup[];
    shops: ShopName[];
    offersNoCategory: boolean;
    offersOnList: boolean;
};
