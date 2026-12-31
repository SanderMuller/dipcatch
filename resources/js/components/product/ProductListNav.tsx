import { ChevronDownIcon, ChevronRightIcon, BuildingStorefrontIcon, QuestionMarkCircleIcon, Squares2X2Icon } from '@heroicons/react/24/outline';
import { useId, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { ShopName } from '@/components/shop/ShopName';
import type { IconType } from '@/components/ui/Button';
import { Heading } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import type { CategoryGroup, FilterChoices, ProductFilters } from '@/types/product-list';

type Props = {
    choices: FilterChoices;
    chosen: ProductFilters;
    onChange: (changes: Partial<ProductFilters>) => void;
};

const rowClass = 'flex h-9 w-full items-center rounded-lg text-start text-base text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white';

/** The categories and shops beside the products, on a wide screen. */
export function ProductListNav({ choices, chosen, onChange }: Props): ReactElement {
    const { categoryGroups, shops, offersNoCategory } = choices;
    const pickCategory = (category: string): void => {
        onChange({ category });
    };
    const pickShop = (shop: string): void => {
        onChange({ shop });
    };

    return (
        <aside className="hidden lg:block" data-test="product-category-nav">
            <Heading level={2} className="px-3 pb-2 text-zinc-500! dark:text-zinc-400!">Categories</Heading>
            <nav aria-label="Categories" className="flex flex-col">
                <NavItem icon={Squares2X2Icon} current={chosen.category === ''} onPick={() => {
                    pickCategory('');
                }}>All categories</NavItem>
                {categoryGroups.map((group) => <Department key={group.value} group={group} category={chosen.category} onPick={pickCategory} />)}
                {offersNoCategory && (
                    <NavItem icon={QuestionMarkCircleIcon} current={chosen.category === 'none'} data-test="product-category-none" onPick={() => {
                        pickCategory('none');
                    }}>No category</NavItem>
                )}
            </nav>

            {/* Narrowed by the category above, so it names only the shops that sell something in it. */}
            {shops.length > 0 && (
                <div data-test="product-shop-nav">
                    <Heading level={2} className="mt-6 px-3 pb-2 text-zinc-500! dark:text-zinc-400!">Shops</Heading>
                    <nav aria-label="Shops" className="flex flex-col">
                        <NavItem icon={BuildingStorefrontIcon} current={chosen.shop === ''} onPick={() => {
                            pickShop('');
                        }}>All shops</NavItem>
                        {shops.map((shop) => (
                            <NavItem key={shop.host} current={chosen.shop === shop.host} onPick={() => {
                                pickShop(shop.host);
                            }}><ShopName shop={shop} /></NavItem>
                        ))}
                    </nav>
                </div>
            )}
        </aside>
    );
}

/** Opens by itself when the choice is in it, and stays as the person left it after that. */
function Department({ group, category, onPick }: { group: CategoryGroup; category: string; onPick: (category: string) => void }): ReactElement {
    const id = useId();
    const holdsChoice = category === group.value || group.categories.some((leaf) => leaf.value === category);
    const [heldChoice, setHeldChoice] = useState(holdsChoice);
    const [open, setOpen] = useState(holdsChoice);
    const Chevron = open ? ChevronDownIcon : ChevronRightIcon;

    if (holdsChoice !== heldChoice) {
        setHeldChoice(holdsChoice);
        setOpen(open || holdsChoice);
    }

    return (
        <div>
            <button type="button" aria-expanded={open} aria-controls={id} className={cn(rowClass, 'mb-0.5')} onClick={() => {
                setOpen(! open);
            }}>
                <span className="ps-3 pe-4"><Chevron className="size-3" aria-hidden="true" /></span>
                {group.label}
            </button>
            <div id={id} hidden={! open} className="relative ps-7">
                <div className="absolute inset-y-[3px] start-0 ms-4 w-px bg-zinc-200 dark:bg-white/30" />
                {[{ value: group.value, label: group.allLabel }, ...group.categories].map((leaf) => (
                    <NavItem key={leaf.value} current={category === leaf.value} onPick={() => {
                        onPick(leaf.value);
                    }}>{leaf.label}</NavItem>
                ))}
            </div>
        </div>
    );
}

function NavItem({ icon: Icon, current, onPick, children, 'data-test': test }: {
    icon?: IconType | undefined;
    current: boolean;
    onPick: () => void;
    children: ReactNode;
    'data-test'?: string | undefined;
}): ReactElement {
    return (
        <button
            type="button"
            onClick={onPick}
            aria-current={current}
            data-test={test}
            className={cn(rowClass, 'my-px gap-3 border px-3', current
                ? 'border-zinc-200 bg-paper font-semibold text-zinc-800! ring-1 ring-line hover:bg-paper! dark:border-transparent dark:text-white!'
                : 'border-transparent')}
        >
            {Icon && <Icon className="size-4 shrink-0" aria-hidden="true" />}
            <span className="min-w-0 flex-1 truncate leading-none">{children}</span>
        </button>
    );
}
