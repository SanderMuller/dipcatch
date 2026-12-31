import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { ProductFilters } from '@/types/product-list';
import { route } from './routes';

const SEARCH_DELAY = 300;

/** What follows from the filters. The rest of the page stays as it is. */
const FILTERED = ['filters', 'products', 'categoryGroups', 'shops', 'searchSuggestions', 'offersNoCategory', 'offersOnList', 'autoCategoriesPromo'];

type FilterControl = {
    /** What the person chose last, ahead of the answer from the server. */
    chosen: ProductFilters;
    search: (text: string) => void;
    change: (changes: Partial<ProductFilters>, onDone?: () => void) => void;
    /** The address of another page of the same results. */
    pageHref: (page: number) => string;
    /** For a link to `pageHref`. */
    filteredProps: string[];
};

/**
 * The product list's filters. They live in the address, so a bookmark opens
 * the same list; a change replaces the address and starts at the first page.
 */
export function useProductFilters(filters: ProductFilters): FilterControl {
    const { url } = usePage();
    const [chosen, setChosen] = useState(filters);
    const latest = useRef(filters);
    const timer = useRef(0);

    const update = useCallback((next: ProductFilters): void => {
        latest.current = next;
        setChosen(next);
    }, []);

    // The answer to an earlier search must not overwrite what was typed since,
    // nor take the space off the end of a word being typed.
    useEffect(() => {
        const typed = latest.current.search;

        update({ ...filters, search: timer.current !== 0 || typed.trim() === filters.search ? typed : filters.search });
    }, [filters, update]);

    useEffect(() => (): void => {
        window.clearTimeout(timer.current);
    }, []);

    // A sort in the address wins over the remembered one, so it stays there.
    const sortInAddress = new URLSearchParams(url.split('?')[1] ?? '').has('sort');

    const visit = (picksSort: boolean, onDone?: () => void): void => {
        window.clearTimeout(timer.current);
        timer.current = 0;

        const back = (): void => {
            update({ ...filters, search: latest.current.search });
        };

        router.get(addressOf(latest.current, picksSort || sortInAddress), {}, {
            only: FILTERED,
            replace: true,
            preserveState: true,
            preserveScroll: true,
            headers: picksSort ? { 'X-Remember-Sort': '1' } : {},
            onSuccess: () => {
                onDone?.();
            },
            onHttpException: back,
            onNetworkError: back,
        });
    };

    return {
        chosen,
        search: (text) => {
            update({ ...latest.current, search: text });
            window.clearTimeout(timer.current);
            timer.current = window.setTimeout(() => {
                visit(false);
            }, SEARCH_DELAY);
        },
        change: (changes, onDone) => {
            const next = { ...latest.current, ...changes };

            // "Best buys here" means nothing without a shop.
            update({ ...next, bestBuy: next.shop !== '' && next.bestBuy });
            visit(changes.sort !== undefined, onDone);
        },
        pageHref: (page) => addressOf(filters, sortInAddress, page),
        filteredProps: FILTERED,
    };
}

function addressOf(filters: ProductFilters, withSort: boolean, page = 1): string {
    return route('app.products.index', {}, {
        q: filters.search.trim(),
        status: filters.status === 'all' ? '' : filters.status,
        category: filters.category,
        shop: filters.shop,
        discounted: filters.discounted,
        bestBuy: filters.bestBuy,
        onList: filters.onList,
        sort: withSort || filters.sort !== 'biggest_drop' ? filters.sort : '',
        page: page === 1 ? '' : page,
    });
}
