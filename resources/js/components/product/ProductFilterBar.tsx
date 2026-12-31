import { MagnifyingGlassIcon } from '@heroicons/react/24/outline';
import type { ReactElement, Ref } from 'react';
import { Segmented, Switch } from '@/components/ui/Choice';
import type { Choice } from '@/components/ui/Choice';
import { Input } from '@/components/ui/Input';
import { NativeSelect } from '@/components/ui/Select';
import type { FilterChoices, ProductFilters, ProductSort, ProductStatus } from '@/types/product-list';

const STATUSES: ReadonlyArray<Choice<ProductStatus>> = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'paused', label: 'Paused' },
];

type Props = {
    chosen: ProductFilters;
    choices: FilterChoices;
    onSearch: (text: string) => void;
    onChange: (changes: Partial<ProductFilters>) => void;
    searchRef: Ref<HTMLInputElement>;
};

/** The search, the filters and the sort above the products they narrow. */
export function ProductFilterBar({ chosen, choices, onSearch, onChange, searchRef }: Props): ReactElement {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <Input
                ref={searchRef}
                wrapperClassName="flex-1"
                icon={MagnifyingGlassIcon}
                value={chosen.search}
                onValueChange={onSearch}
                placeholder="Search your products"
                aria-label="Search your products"
                data-test="product-search"
                clearable
                autoComplete="off"
                data-1p-ignore
            />

            <Segmented aria-label="Show" value={chosen.status} options={STATUSES} onChange={(status) => {
                onChange({ status });
            }} />

            {/* An active drop, or a deal running now at the cheapest or best-value shop. */}
            <FilterSwitch label="Only discounts" checked={chosen.discounted} data-test="product-discount-filter" onChange={(discounted) => {
                onChange({ discounted });
            }} />
            {choices.offersOnList && (
                <FilterSwitch label="On shopping list" checked={chosen.onList} data-test="product-on-list-filter" onChange={(onList) => {
                    onChange({ onList });
                }} />
            )}
            {/* The dashboard's best buys at the chosen shop: the shop the product card price comes from. */}
            {chosen.shop !== '' && (
                <FilterSwitch label="Best buys here" checked={chosen.bestBuy} data-test="product-best-buy-filter" onChange={(bestBuy) => {
                    onChange({ bestBuy });
                }} />
            )}

            <NarrowFilters chosen={chosen} choices={choices} onChange={onChange} />

            <div className="w-full max-w-56">
                <NativeSelect aria-label="Sort by" value={chosen.sort} data-test="product-sort" onValueChange={(sort) => {
                    onChange({ sort: sort as ProductSort });
                }}>
                    <option value="biggest_drop">Biggest drop first</option>
                    <option value="created_at">Newest first</option>
                    <option value="title">Name A-Z</option>
                    <option value="cheapest_price">Lowest price first</option>
                </NativeSelect>
            </div>
        </div>
    );
}

function FilterSwitch(props: { label: string; checked: boolean; onChange: (checked: boolean) => void; 'data-test': string }): ReactElement {
    return <Switch {...props} className="items-center! gap-2!" />;
}

/**
 * The categories and shops as selects. A wide screen lists them beside the
 * products instead. An optgroup label cannot be picked, so each department
 * opens with an option that stands for the whole department.
 */
function NarrowFilters({ chosen, choices, onChange }: Pick<Props, 'chosen' | 'choices' | 'onChange'>): ReactElement {
    return (
        <>
            <div className="w-full max-w-56 lg:hidden">
                <NativeSelect aria-label="Category" value={chosen.category} data-test="product-category-filter" onValueChange={(category) => {
                    onChange({ category });
                }}>
                    <option value="">All categories</option>
                    {choices.categoryGroups.map((group) => (
                        <optgroup key={group.value} label={group.label}>
                            <option value={group.value}>{group.allLabel}</option>
                            {group.categories.map((leaf) => <option key={leaf.value} value={leaf.value}>{leaf.label}</option>)}
                        </optgroup>
                    ))}
                    {choices.offersNoCategory && <option value="none">No category</option>}
                </NativeSelect>
            </div>

            {choices.shops.length > 0 && (
                <div className="w-full max-w-56 lg:hidden">
                    <NativeSelect aria-label="Shop" value={chosen.shop} data-test="product-shop-filter" onValueChange={(shop) => {
                        onChange({ shop });
                    }}>
                        <option value="">All shops</option>
                        {choices.shops.map((shop) => <option key={shop.host} value={shop.host}>{shop.name}</option>)}
                    </NativeSelect>
                </div>
            )}
        </>
    );
}
