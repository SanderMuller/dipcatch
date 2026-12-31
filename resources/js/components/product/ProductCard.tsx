import { BellAlertIcon, CheckIcon, ListBulletIcon, PauseCircleIcon, XMarkIcon } from '@heroicons/react/16/solid';
import { Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { Badge } from '@/components/ui/Badge';
import { PackLine, PriceVerdict, ShopPrice } from '@/components/shop/Price';
import { ShopDeal } from '@/components/shop/ShopDeal';
import { ShopName, ShopRowLink } from '@/components/shop/ShopName';
import { cn } from '@/lib/cn';
import { flyToList } from '@/lib/flyToList';
import { route } from '@/lib/routes';
import { withListed, withoutListed } from '@/lib/shoppingMenu';
import { besideOthers } from '@/lib/visits';
import type { CardShop, HeadlinePrice, ProductCard as ProductCardData } from '@/types/generated';
import type { SharedProps } from '@/types/shell';
import type { ProductPage } from '@/types/product-list';
import { CardDetailsTooltip } from './CardDetails';
import { ProductThumb } from './ProductThumb';

const overlay = 'bg-white/90 shadow-xs ring-1 ring-black/5 backdrop-blur-sm dark:bg-zinc-800/90 dark:ring-white/10';

const small = 'text-xs text-zinc-500 dark:text-zinc-400';

/** The list the cards sit in. */
export function ProductGrid({ children, columns = 5, className }: { children: ReactNode; columns?: 4 | 5 | undefined; className?: string | undefined }): ReactElement {
    return (
        <ul role="list" className={cn('grid grid-cols-1 gap-4 sm:grid-cols-2', columns === 5 ? 'md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5' : 'md:grid-cols-3 xl:grid-cols-4', className)}>
            {children}
        </ul>
    );
}

/**
 * One product. Hover shows the fuller story: the discount in full and every
 * shop. `listToggle` turns the "On list" label into a button.
 */
export function ProductCard({ product, listToggle = false, children, className }: {
    product: ProductCardData;
    listToggle?: boolean | undefined;
    /** Between the prices and the shops. */
    children?: ReactNode;
    className?: string | undefined;
}): ReactElement {
    return (
        <CardDetailsTooltip productId={product.id}>
            <article
                data-test="product-card"
                className={cn(
                    'group relative flex h-full flex-col overflow-hidden rounded-2xl transition',
                    product.active
                        ? 'bg-paper shadow-xs ring-1 ring-line hover:shadow-md dark:shadow-none'
                        : 'border border-dashed border-zinc-300 bg-zinc-100/70 dark:border-white/15 dark:bg-zinc-900/40',
                    className,
                )}
            >
                <div className="relative p-3 pb-0">
                    <ProductThumb src={product.image} size="aspect-[4/3] w-full" className={product.active ? undefined : 'opacity-40 grayscale'} flySource />
                    <CornerLabel product={product} />
                    {listToggle && <ListToggle product={product} />}
                    {! listToggle && product.onList && (
                        <span className={cn('absolute top-5 left-5 flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-200', overlay)} data-test="on-list-label">
                            <ListBulletIcon className="size-3.5" aria-hidden="true" />
                            <span aria-hidden="true">On list</span>
                            <span className="sr-only">On your shopping list</span>
                        </span>
                    )}
                </div>

                <div className={cn('flex min-w-0 flex-1 flex-col p-4', { 'opacity-60': ! product.active })}>
                    {/* Stretched over the whole card. The shop links sit above it with z-10. */}
                    <Link
                        prefetch
                        href={route('app.products.show', { product: product.id })}
                        className="line-clamp-2 font-medium text-zinc-900 group-hover:underline after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-zinc-900 dark:text-white dark:focus-visible:after:outline-white"
                    >
                        {product.title}
                    </Link>
                    {product.category !== null && <span className="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="product-category-badge">{product.category}</span>}

                    <CardPrice price={product.price} className="mt-3" />
                    <PriceVerdict verdict={product.verdict} range={false} className="mt-1.5" />
                    <CardNotes product={product} />
                    {children}
                    {product.shops.length > 0 && <CardShops product={product} />}
                    {product.bestShop !== null && (
                        <div className="mt-auto space-y-2 pt-4">
                            <ShopDeal deal={product.bestShop.deal} />
                            <div className="relative z-10 w-fit">
                                <ShopRowLink shop={product.bestShop.shop} deadline={product.bestShop.deadline} />
                            </div>
                        </div>
                    )}
                </div>
            </article>
        </CardDetailsTooltip>
    );
}

/** Outside the faded picture, so the label itself stays readable. */
function CornerLabel({ product }: { product: ProductCardData }): ReactElement | null {
    if (! product.active) {
        return (
            <span className={cn('absolute top-5 right-5 flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-200', overlay)} data-test="paused-label">
                <PauseCircleIcon className="size-3.5" aria-hidden="true" />
                Paused
            </span>
        );
    }

    if (! product.atTarget) {
        return null;
    }

    return (
        <span className={cn('absolute top-5 right-5 flex size-8 items-center justify-center rounded-full text-emerald-600 dark:text-emerald-400', overlay)} data-test="at-target-badge">
            <BellAlertIcon className="size-4" aria-hidden="true" />
            <span className="absolute -top-0.5 -right-0.5 flex size-2.5" aria-hidden="true">
                <span className="absolute inline-flex size-full rounded-full bg-emerald-400 opacity-75 motion-safe:animate-ping" />
                <span className="relative inline-flex size-2.5 rounded-full bg-emerald-500" />
            </span>
            <span className="sr-only">At or under your target price</span>
        </span>
    );
}

type ListProps = SharedProps & { products: ProductPage };

/** The page and the list menu with a product on or off the list, until the server says so. */
function onListProps({ products, shoppingMenu }: ListProps, id: string, onList: boolean): Partial<ListProps> {
    const change = onList ? withListed : withoutListed;

    return {
        products: { ...products, cards: products.cards.map((card) => card.id === id ? { ...card, onList } : card) },
        ...(shoppingMenu === undefined ? {} : { shoppingMenu: change(shoppingMenu, id) }),
    };
}

/**
 * Above the link stretched over the card, so a click adds rather than opens
 * the product. Both states are 32px tall and ::before widens the hit area, so
 * a second click right after adding still lands here, not on the link.
 */
function ListToggle({ product }: { product: ProductCardData }): ReactElement {
    const button = useRef<HTMLButtonElement>(null);
    const [sending, setSending] = useState(false);

    const toggle = (): void => {
        if (sending) {
            return;
        }

        const options = {
            ...besideOthers,
            preserveScroll: true,
            preserveState: true,
            only: ['products', 'offersOnList', 'shoppingMenu'],
            onStart: (): void => {
                setSending(true);
            },
            onFinish: (): void => {
                setSending(false);
            },
        };

        if (product.onList) {
            router
                .optimistic<ListProps>((props) => onListProps(props, product.id, false))
                .delete(route('app.shopping-list.items.destroy', { product: product.id }), options);

            return;
        }

        flyToList(button.current?.closest('article')?.querySelector<HTMLElement>('[data-fly-source]') ?? null);
        router
            .optimistic<ListProps>((props) => onListProps(props, product.id, true))
            .post(route('app.shopping-list.items.store', { product: product.id }), {}, options);
    };

    return (
        <button
            ref={button}
            type="button"
            onClick={toggle}
            aria-label={product.onList ? `Remove ${product.title} from shopping list` : `Add ${product.title} to shopping list`}
            data-test="card-list-toggle"
            className={cn(
                'absolute top-5 left-5 z-10 flex h-8 items-center gap-1 rounded-full text-xs font-medium shadow-xs ring-1 backdrop-blur-sm transition before:absolute before:-inset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 dark:focus-visible:outline-white',
                product.onList
                    ? 'group/list bg-white/90 px-3 text-zinc-700 ring-black/5 hover:bg-red-50 hover:text-red-700 hover:ring-red-200 focus-visible:bg-red-50 focus-visible:text-red-700 dark:bg-zinc-800/90 dark:text-zinc-200 dark:ring-white/10 dark:hover:bg-red-950/80 dark:hover:text-red-200 dark:focus-visible:bg-red-950/80 dark:focus-visible:text-red-200'
                    : 'group/add size-8 justify-center bg-white/90 text-zinc-600 ring-black/5 hover:bg-white hover:text-zinc-900 dark:bg-zinc-800/90 dark:text-zinc-300 dark:ring-white/10 dark:hover:text-white',
            )}
        >
            {product.onList
                ? (
                    <>
                        {/* Says what a click does once the pointer or focus is on it. */}
                        <span className="flex items-center gap-1 group-hover/list:hidden group-focus-visible/list:hidden" aria-hidden="true"><CheckIcon className="size-3.5" />On list</span>
                        <span className="hidden items-center gap-1 group-hover/list:flex group-focus-visible/list:flex" aria-hidden="true"><XMarkIcon className="size-3.5" />Remove</span>
                    </>
                )
                : (
                    <>
                        <ListBulletIcon className="size-4" aria-hidden="true" />
                        <span
                            className="pointer-events-none absolute top-full left-0 mt-2 rounded-md bg-zinc-800 px-2 py-1 text-xs font-medium whitespace-nowrap text-white opacity-0 shadow-sm transition-opacity duration-150 group-hover/add:opacity-100 group-hover/add:delay-200 group-focus-visible/add:opacity-100 dark:bg-white dark:text-zinc-900"
                            aria-hidden="true"
                            data-test="card-list-tooltip"
                        >
                            Add to shopping list
                        </span>
                    </>
                )}
        </button>
    );
}

export function CardPrice({ price, className }: { price: HeadlinePrice; className?: string | undefined }): ReactElement {
    return (
        <div className={cn('tabular-nums', className)}>
            {! price.active && <span className="text-xs text-zinc-500 dark:text-zinc-400">Last price read</span>}
            <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span className={cn('text-2xl font-semibold tracking-tight', price.active ? 'text-brand' : 'text-zinc-900 dark:text-white')}>{price.text}</span>
                {price.was !== null && (price.was.struck
                    ? <del className="text-sm text-zinc-500 decoration-1 dark:text-zinc-400" title={price.was.title ?? undefined}>{price.was.text}</del>
                    : <span className="text-sm text-zinc-500 dark:text-zinc-400">{price.was.text}</span>)}
                {price.drop !== null && (
                    <span
                        className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', price.active ? 'bg-savings/10 text-savings-strong' : 'bg-zinc-200 text-zinc-600 dark:bg-white/10 dark:text-zinc-300')}
                        data-test="drop-badge"
                        title={price.drop.measured}
                    >
                        −{price.drop.percent}%
                    </span>
                )}
            </div>
        </div>
    );
}

/** The lines under the price: the pack or the price per unit, the deal, and the lowest pack price. */
function CardNotes({ product }: { product: ProductCardData }): ReactElement {
    return (
        <>
            {product.pack !== null && (
                <div className={small}>
                    <PackLine line={product.pack} bundle={false} />
                    {product.regularUnitPrice !== null && <> · regular <del title="Regular price" className="decoration-1">{product.regularUnitPrice}</del></>}
                </div>
            )}
            {product.unitLine !== null && <div className={cn(small, 'tabular-nums')} data-test="card-unit-line">{product.unitLine}</div>}
            {product.deal !== null && (
                <div className="mt-1 text-xs text-zinc-600 dark:text-zinc-300" data-test="card-deal">
                    <Badge size="sm" color="amber" className="me-1">Deal</Badge>{product.deal}
                </div>
            )}
            {product.lowest !== null && (
                <div className={cn(small, 'mt-1')} data-test="lowest-price-note">
                    {product.lowest.text}
                    {product.lowest.deal !== null && <> · <span className="text-zinc-600 dark:text-zinc-300">{product.lowest.deal}</span></>}
                </div>
            )}
        </>
    );
}

/** The shop behind the card's figure comes first and alone in bold. */
function CardShops({ product }: { product: ProductCardData }): ReactElement {
    return (
        <ul className="@container mt-auto space-y-1 pt-4 text-sm">
            {product.shops.map((row) => <CardShopRow key={row.shop.href} row={row} />)}
            {product.moreShops > 0 && (
                <li>
                    <Link prefetch href={route('app.products.show', { product: product.id })} className="text-xs text-zinc-500 hover:underline dark:text-zinc-400">
                        +{product.moreShops} more {product.moreShops === 1 ? 'shop' : 'shops'}
                    </Link>
                </li>
            )}
        </ul>
    );
}

function CardShopRow({ row }: { row: CardShop }): ReactElement {
    return (
        <li className="flex items-center justify-between gap-3">
            {/* The name gives way before the prices do: it truncates, they never wrap. */}
            <span className="flex min-w-0 items-center gap-x-1 text-zinc-500 dark:text-zinc-400">
                <a href={row.shop.href} target="_blank" rel={row.shop.rel} className="relative z-10 inline-flex min-w-0 items-center gap-1.5 hover:underline"><ShopName shop={row.shop} /></a>
                {row.deadline !== null && <span className="truncate"> · {row.deadline}</span>}
            </span>
            <span className={cn('flex shrink-0 items-baseline gap-x-1.5 tabular-nums', row.isBest ? 'font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 dark:text-zinc-400')}>
                {row.unitPrice === null
                    ? <ShopPrice price={row.price} />
                    : (
                        <>
                            <span>{row.unitPrice}</span>
                            {/* Only where the row has room: a narrow card keeps the figure it compares on. */}
                            {row.price !== null && <span className="hidden text-xs font-normal text-zinc-500 @[17rem]:inline dark:text-zinc-400">{row.price.text}</span>}
                        </>
                    )}
            </span>
        </li>
    );
}
