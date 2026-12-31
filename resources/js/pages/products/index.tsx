import { SparklesIcon } from '@heroicons/react/16/solid';
import { Squares2X2Icon } from '@heroicons/react/20/solid';
import { Fragment, useRef } from 'react';
import type { ReactElement, RefObject } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { ProductCard, ProductGrid } from '@/components/product/ProductCard';
import { ProductFilterBar } from '@/components/product/ProductFilterBar';
import { ProductListNav } from '@/components/product/ProductListNav';
import { TrackProductButton } from '@/components/product/TrackProductButton';
import { ProHint } from '@/components/shell/Pro';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Pagination } from '@/components/ui/Pagination';
import { Heading, Text } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import { useProductFilters } from '@/lib/useProductFilters';
import type { AiPrompt } from '@/types/generated';
import type { FilterChoices, ProductFilters, ProductPage, SearchSuggestion } from '@/types/product-list';

type Props = FilterChoices & {
    filters: ProductFilters;
    products: ProductPage;
    searchSuggestions: SearchSuggestion[];
    autoCategoriesPromo: { offersTrial: boolean } | null;
    canAddProduct: boolean;
    productLimitHint: string | null;
    aiPrompt: AiPrompt | null;
};

export default function ProductsIndex({ filters, products, searchSuggestions, autoCategoriesPromo, canAddProduct, productLimitHint, aiPrompt, ...choices }: Props): ReactElement {
    const { chosen, search, change, pageHref, filteredProps } = useProductFilters(filters);
    const searchField = useRef<HTMLInputElement>(null);

    return (
        <div>
            <Heading size="xl" level={1} className="text-2xl! font-semibold! tracking-tight sm:text-3xl!">Products</Heading>
            <Text as="p" className="mt-1 dark:text-zinc-400!">Everything you follow. Biggest drops first, until you sort them another way.</Text>

            {productLimitHint !== null && <ProHint className="mt-6" data-test="product-limit-pro-hint">{productLimitHint}</ProHint>}

            {/* The add action sits above the categories, and the search and the filters above the products they narrow. */}
            <div className="mt-6 grid gap-3 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-x-8 lg:gap-y-6">
                <div>
                    <TrackProductButton canAdd={canAddProduct} />
                </div>

                <ProductFilterBar chosen={chosen} choices={choices} onSearch={search} onChange={change} searchRef={searchField} />
                <ProductListNav chosen={chosen} choices={choices} onChange={change} />

                <div className="mt-3 min-w-0 lg:mt-0">
                    <SearchSuggestions suggestions={searchSuggestions} searchField={searchField} onTake={change} />
                    {autoCategoriesPromo !== null && <AutoCategoriesPromo offersTrial={autoCategoriesPromo.offersTrial} />}
                    <AiFeaturePrompt prompt={aiPrompt} className="mb-6" />
                    <Products products={products} />
                    <Pagination {...products.pagination} hrefFor={pageHref} only={filteredProps} className="mt-6" />
                </div>
            </div>
        </div>
    );
}

function Products({ products }: { products: ProductPage }): ReactElement {
    return (
        <ProductGrid columns={4}>
            {products.cards.map((product) => (
                <Fragment key={product.id}>
                    {product.divider !== null && (
                        <li className="col-span-full flex items-center gap-3 py-1" data-test={`${product.divider.key}-divider`}>
                            <span className="h-px flex-1 bg-zinc-300 dark:bg-white/15" />
                            <span className="text-sm font-medium text-zinc-600 dark:text-zinc-300">{product.divider.label}</span>
                            <span className="h-px flex-1 bg-zinc-300 dark:bg-white/15" />
                        </li>
                    )}
                    <li className="min-w-0">
                        <ProductCard product={product} listToggle />
                    </li>
                </Fragment>
            ))}
            {products.emptyMessage !== null && <li className="col-span-full py-10 text-center"><Text as="p">{products.emptyMessage}</Text></li>}
        </ProductGrid>
    );
}

/**
 * Above the results: a title can match the same word, and the filter must
 * stay in view. A chip takes the place of the search, and the row goes once
 * one is taken, so focus moves back to the search field.
 */
function SearchSuggestions({ suggestions, searchField, onTake }: {
    suggestions: SearchSuggestion[];
    searchField: RefObject<HTMLInputElement | null>;
    onTake: (changes: Partial<ProductFilters>, onDone: () => void) => void;
}): ReactElement | null {
    if (suggestions.length === 0) {
        return null;
    }

    return (
        <div className="mb-6 flex flex-wrap items-center gap-2" data-test="search-suggestions">
            <Text as="p" className="dark:text-zinc-400!">Filter by</Text>
            {suggestions.map(({ kind, key, label, favicon }) => (
                <Button
                    key={`${kind}-${key}`}
                    size="sm"
                    className="gap-2! rounded-full!"
                    icon={kind === 'category' ? Squares2X2Icon : undefined}
                    aria-label={`Filter by ${kind} ${label}`}
                    data-test={`suggest-${kind}`}
                    onClick={() => {
                        onTake({ search: '', [kind]: key }, () => searchField.current?.focus());
                    }}
                >
                    {favicon !== null && <img src={favicon} alt="" loading="lazy" className="size-4 shrink-0 rounded-sm" />}
                    {label}
                </Button>
            ))}
        </div>
    );
}

function AutoCategoriesPromo({ offersTrial }: { offersTrial: boolean }): ReactElement {
    return (
        <Callout
            variant="warning"
            icon={SparklesIcon}
            className="mb-6"
            data-test="auto-categories-promo"
            heading="Let Pro sort your products"
            actions={<ButtonLink size="sm" variant="primary" href={route('app.pro')}>{offersTrial ? 'Try Pro' : 'Get Pro'}</ButtonLink>}
        >
            With Pro, switch on automatic categories in your settings and DipCatch sorts your products, the ones already here too.
        </Callout>
    );
}
