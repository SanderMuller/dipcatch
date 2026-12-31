import { CheckIcon, ExclamationCircleIcon, ExclamationTriangleIcon, PrinterIcon, TrashIcon, XMarkIcon } from '@heroicons/react/16/solid';
import { ListBulletIcon } from '@heroicons/react/24/outline';
import type { VisitOptions } from '@inertiajs/core';
import { Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, RefObject } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { ShopName } from '@/components/shop/ShopName';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Modal, ModalActions } from '@/components/ui/Modal';
import { Heading, Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import { withoutListed } from '@/lib/shoppingMenu';
import type { ShopName as ShopNameData } from '@/types/generated';
import type { SharedProps } from '@/types/shell';

type Item = {
    id: string;
    title: string;
    image: string | null;
    crossedOff: boolean;
    /** Null while no shop sells it. */
    price: string | null;
    /** The skipped shop that has it, for a product no other shop sells. */
    soldAt: ShopNameData | null;
    pack: string | null;
    deal: string | null;
};

type Group = {
    /** Null for the products no shop sells now, and for those only at skipped shops. */
    shop: ShopNameData | null;
    skipped: boolean;
    open: number;
    items: Item[];
};

type ShopChoice = ShopNameData & { going: boolean; toBuy: number };

export type ShoppingListData = {
    openCount: number;
    crossedOffCount: number;
    shopCount: number;
    shops: ShopChoice[];
    groups: Group[];
};

/** What a change to the list asks for again; the rest of the page stays the same. */
const LIST = ['list', 'shoppingMenu'];

type Props = {
    list: ShoppingListData;
    /** The shops the user is not going to this time. */
    skip: string[];
    /** The date on a printed list. */
    today: string;
};

type Actions = {
    toggleShop: (host: string) => void;
    crossOff: (item: Item) => void;
    remove: (item: Item) => void;
};

/**
 * In the shop the connection is slow, and a shop choice can cross a change to
 * an item. So a change to an item brings no list with it: the list loads again
 * after it, for the shops that are chosen by then. Also when the change failed.
 */
function useListActions(skip: string[]): Actions {
    /** The choice on its way to the server. */
    const choosing = useRef<string[] | null>(null);
    const changedMeanwhile = useRef(false);
    const stopLoading = useRef<(() => void) | null>(null);

    const loadList = (): void => {
        stopLoading.current?.();

        if (choosing.current !== null) {
            changedMeanwhile.current = true;

            return;
        }

        router.reload({
            only: LIST,
            onCancelToken: ({ cancel }) => {
                stopLoading.current = cancel;
            },
        });
    };

    const change: VisitOptions = { async: true, preserveScroll: true, preserveUrl: true, only: ['shoppingMenu'], onFinish: loadList };

    return {
        // The choice lives in the address, so a printed or shared link keeps it.
        toggleShop: (host) => {
            const from = choosing.current ?? skip;
            const next = from.includes(host) ? from.filter((skipped) => skipped !== host) : [...from, host];

            stopLoading.current?.();
            choosing.current = next;
            router.get(route('app.shopping-list', {}, { skip: next }), {}, {
                replace: true,
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    // A later choice took over.
                    if (choosing.current !== next) {
                        return;
                    }

                    choosing.current = null;

                    if (changedMeanwhile.current) {
                        changedMeanwhile.current = false;
                        loadList();
                    }
                },
            });
        },
        crossOff: ({ id, crossedOff }) => {
            router
                .optimistic<Props>(({ list }) => ({ list: { ...list, groups: list.groups.map((group) => markItem(group, id, ! crossedOff)) } }))
                .patch(route('app.shopping-list.items.update', { product: id }), { crossed_off: ! crossedOff }, change);
        },
        remove: ({ id }) => {
            router
                .optimistic<Props & SharedProps>(({ list, shoppingMenu }) => ({
                    list: withoutItem(list, id),
                    ...(shoppingMenu === undefined ? {} : { shoppingMenu: withoutListed(shoppingMenu, id) }),
                }))
                .delete(route('app.shopping-list.items.destroy', { product: id }), change);
        },
    };
}

/** Where focus goes when the button that had it is gone. */
function focusHeading(): void {
    document.getElementById('shopping-list-heading')?.focus();
}

export default function ShoppingList({ list, skip, today }: Props): ReactElement {
    const actions = useListActions(skip);
    const isEmpty = list.openCount + list.crossedOffCount === 0;

    return (
        <div className="print:text-[11pt] print:text-black">
            <div className="flex flex-wrap items-end justify-between gap-4 print:mb-6 print:border-b-2 print:border-black print:pb-3">
                <div>
                    <Heading size="xl" level={1} id="shopping-list-heading" tabIndex={-1} className="text-2xl! font-semibold! tracking-tight focus:outline-none sm:text-3xl! print:text-[20pt]! print:text-black!">Shopping list</Heading>
                    {! isEmpty && (
                        <Text className="mt-1 dark:text-zinc-400! print:text-zinc-700!" data-test="shopping-list-open-count">
                            <span className="hidden print:inline">{today} · </span>
                            {list.openCount} to buy{list.shopCount > 1 && ` · at ${list.shopCount} shops`}
                        </Text>
                    )}
                </div>

                {! isEmpty && (
                    <div className="flex items-center gap-2 print:hidden">
                        <ClearCrossedOff count={list.crossedOffCount} />
                        <Button
                            size="sm"
                            icon={PrinterIcon}
                            onClick={() => {
                                window.print();
                            }}
                            data-test="shopping-list-print"
                        >
                            Print
                        </Button>
                    </div>
                )}
            </div>

            {list.shops.length > 1 && <ShopChoices shops={list.shops} onToggle={actions.toggleShop} />}

            {isEmpty
                ? <EmptyList />
                : (
                    <>
                        <div className="mt-6 grid gap-5 print:mt-0 print:block">
                            {list.groups.map((group) => <GroupSection key={groupKey(group)} group={group} actions={actions} />)}
                        </div>
                        <p className="mt-8 hidden text-[8pt] text-zinc-500 print:block">Prices as DipCatch last read them. Check the shelf before you buy. · dipcatch.eu</p>
                    </>
                )}
        </div>
    );
}

function groupKey({ shop, skipped }: Group): string {
    return skipped ? 'skipped' : shop?.host ?? 'none';
}

function EmptyList(): ReactElement {
    return (
        <Card className="mt-8 text-center" data-test="shopping-list-empty">
            <ListBulletIcon className="mx-auto size-8 text-zinc-400" aria-hidden="true" />
            <Heading size="lg" level={2} className="mt-3">Your shopping list is empty.</Heading>
            <Text className="mt-1">Add products from their page with Add to shopping list.</Text>
            <ButtonLink size="sm" className="mt-4" href={route('app.products.index')}>Go to your products</ButtonLink>
        </Card>
    );
}

function ClearCrossedOff({ count }: { count: number }): ReactElement {
    // Counted when the dialog opens: it still says that number while it closes.
    const [asked, setAsked] = useState(count);
    const [open, setOpen] = useState(false);
    const [clearing, setClearing] = useState(false);
    const cleared = useRef(false);

    const close = (): void => {
        setOpen(false);
    };

    const clear = (): void => {
        router.delete(route('app.shopping-list.clear-crossed-off'), {
            preserveScroll: true,
            only: LIST,
            onStart: () => {
                setClearing(true);
            },
            onSuccess: () => {
                cleared.current = true;
                close();
            },
            onFinish: () => {
                setClearing(false);
            },
        });
    };

    return (
        <>
            {count > 0 && (
                <Button
                    size="sm"
                    variant="ghost"
                    icon={TrashIcon}
                    onClick={() => {
                        setAsked(count);
                        setOpen(true);
                    }}
                    data-test="shopping-list-clear"
                >
                    Clear crossed off ({count})
                </Button>
            )}
            <Modal
                open={open}
                onClose={close}
                className="max-w-md"
                title={`Remove ${asked} crossed-off ${asked === 1 ? 'item' : 'items'} from the list?`}
                description="The products stay tracked. Only the list forgets them."
            >
                <FocusHeadingOnceGone when={cleared} />
                <ModalActions>
                    <Button variant="ghost" onClick={close}>Cancel</Button>
                    <Button variant="primary" loading={clearing} onClick={clear} data-test="shopping-list-clear-confirm">Clear crossed off</Button>
                </ModalActions>
            </Modal>
        </>
    );
}

/**
 * The dialog keeps the focus until it is gone, and then gives it to whatever
 * had it before: the button that opened it is not there any more.
 */
function FocusHeadingOnceGone({ when }: { when: RefObject<boolean> }): null {
    useEffect(() => (): void => {
        if (when.current) {
            when.current = false;
            window.setTimeout(focusHeading);
        }
    }, [when]);

    return null;
}

/** Which shops this trip goes to. A skipped shop's products move to their best buy at the shops that are left. */
function ShopChoices({ shops, onToggle }: { shops: ShopChoice[]; onToggle: Actions['toggleShop'] }): ReactElement {
    return (
        <div className="mt-5 print:hidden" data-test="shopping-list-shops">
            <p id="shopping-list-shops-label" className="text-sm font-medium text-zinc-700 dark:text-zinc-300">Shops you are going to</p>
            <div className="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="shopping-list-shops-label">
                {shops.map((shop) => {
                    const Icon = shop.going ? CheckIcon : XMarkIcon;

                    return (
                        <button
                            key={shop.host}
                            type="button"
                            aria-pressed={shop.going}
                            onClick={() => {
                                onToggle(shop.host);
                            }}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full py-1 pr-3 pl-2 text-sm font-medium ring-1 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                                shop.going
                                    ? 'bg-paper text-zinc-900 shadow-xs ring-line hover:bg-canvas dark:text-white'
                                    : 'bg-transparent text-zinc-500 line-through ring-zinc-300 hover:text-zinc-700 dark:text-zinc-400 dark:ring-white/15',
                            )}
                            data-test="shopping-list-shop-toggle"
                        >
                            <Icon className={cn('size-4', { 'text-savings-strong': shop.going })} aria-hidden="true" />
                            <ShopName shop={shop} />
                            {shop.going && shop.toBuy > 0 && <span className="text-xs text-zinc-500 tabular-nums dark:text-zinc-400" title={`${shop.toBuy} to buy here`}>{shop.toBuy}</span>}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

function GroupSection({ group, actions }: { group: Group; actions: Actions }): ReactElement {
    return (
        // A plain section rather than `<Card>`: the card's own border and radius
        // survive print styles and box every group.
        <section
            className={cn(
                'overflow-hidden rounded-2xl print:mb-6 print:overflow-visible print:rounded-none print:bg-transparent print:shadow-none print:ring-0',
                // Not a stop on this trip: dashed and amber, so it reads as
                // left over rather than as another shop.
                group.skipped
                    ? 'border-2 border-dashed border-amber-300 bg-amber-50/60 dark:border-amber-500/40 dark:bg-amber-950/20'
                    : 'bg-paper shadow-xs ring-1 ring-line dark:shadow-none',
                { 'print:hidden': group.open === 0 },
            )}
            data-test="shopping-list-group"
        >
            <div
                className={cn(
                    'flex items-center justify-between gap-3 border-b px-4 py-2.5 break-after-avoid print:border-black print:bg-transparent print:px-0 print:py-1',
                    group.skipped
                        ? 'border-amber-200 bg-amber-100/60 text-amber-900 dark:border-amber-500/30 dark:bg-amber-900/30 dark:text-amber-100'
                        : 'border-line bg-zinc-50/70 dark:bg-white/5',
                )}
            >
                <h2 className="flex min-w-0 items-center gap-2 text-base font-semibold print:text-[13pt]"><GroupTitle group={group} /></h2>
                <span className="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600 tabular-nums dark:bg-white/10 dark:text-zinc-300 print:bg-transparent print:p-0 print:text-[9pt] print:text-zinc-600">
                    {group.open} to buy
                </span>
            </div>

            <ul role="list" className="divide-y divide-line print:divide-zinc-300">
                {group.items.map((item) => <ItemRow key={item.id} item={item} actions={actions} />)}
            </ul>
        </section>
    );
}

function GroupTitle({ group }: { group: Group }): ReactElement {
    if (group.skipped) {
        return (
            <>
                <ExclamationTriangleIcon className="size-4 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                <span>Only at shops you skip</span>
                <span className="text-sm font-normal text-amber-800/80 dark:text-amber-200/80 print:hidden">Not on this trip</span>
            </>
        );
    }

    if (group.shop === null) {
        return (
            <>
                <ExclamationCircleIcon className="size-4 text-zinc-400" aria-hidden="true" />
                <span>No shop sells this now</span>
            </>
        );
    }

    return <ShopName shop={group.shop} />;
}

function markItem(group: Group, id: string, crossedOff: boolean): Group {
    return { ...group, items: group.items.map((item) => item.id === id ? { ...item, crossedOff } : item) };
}

function withoutItem(list: ShoppingListData, id: string): ShoppingListData {
    const removed = list.groups.flatMap((group) => group.items).find((item) => item.id === id);

    if (removed === undefined) {
        return list;
    }

    const open = removed.crossedOff ? 0 : 1;

    return {
        ...list,
        openCount: list.openCount - open,
        crossedOffCount: list.crossedOffCount - (1 - open),
        groups: list.groups
            .map((group) => group.items.includes(removed) ? { ...group, open: group.open - open, items: group.items.filter((item) => item !== removed) } : group)
            .filter((group) => group.items.length > 0),
    };
}

function ItemRow({ item, actions }: { item: Item; actions: Actions }): ReactElement {
    return (
        <li
            className={cn('flex items-center gap-3 px-4 py-3 break-inside-avoid print:px-0 print:py-2', { 'bg-zinc-50/60 dark:bg-white/[0.02] print:hidden': item.crossedOff })}
            data-test="shopping-list-item"
        >
            <input
                type="checkbox"
                id={`shopping-item-${item.id}`}
                className="size-5 shrink-0 cursor-pointer rounded-md border-zinc-300 text-brand focus:ring-brand dark:border-zinc-600 dark:bg-zinc-800 print:hidden"
                checked={item.crossedOff}
                onChange={() => {
                    actions.crossOff(item);
                }}
                aria-label={item.crossedOff ? `Put ${item.title} back on the list` : `Cross off ${item.title}`}
            />
            <span className="hidden size-[5mm] shrink-0 rounded-[1mm] border-[1.5pt] border-black print:inline-block" aria-hidden="true" />

            <ProductThumb src={item.image} size="size-12" className={cn('print:hidden', { 'opacity-50 grayscale': item.crossedOff })} />

            <div className="min-w-0 flex-1">
                <Link
                    prefetch
                    href={route('app.products.show', { product: item.id })}
                    className={cn('block truncate font-medium underline-offset-4 hover:underline print:whitespace-normal print:text-black print:no-underline', { 'text-zinc-500 line-through dark:text-zinc-400': item.crossedOff })}
                >
                    {item.title}
                </Link>
                {item.soldAt !== null && ! item.crossedOff && <SoldAtSkippedShop shop={item.soldAt} onToggle={actions.toggleShop} />}
                {! item.crossedOff && <ItemDetails pack={item.pack} deal={item.deal} />}
            </div>

            <span
                className={cn('shrink-0 text-right text-sm tabular-nums print:text-[11pt] print:text-black', item.crossedOff ? 'font-normal text-zinc-500 dark:text-zinc-400' : 'font-semibold text-brand')}
                data-test="shopping-list-price"
            >
                {item.price}
            </span>

            <Button
                size="xs"
                variant="ghost"
                icon={XMarkIcon}
                className="print:hidden"
                onClick={() => {
                    focusHeading();
                    actions.remove(item);
                }}
                aria-label={`Remove ${item.title} from shopping list`}
            />
        </li>
    );
}

function SoldAtSkippedShop({ shop, onToggle }: { shop: ShopNameData; onToggle: Actions['toggleShop'] }): ReactElement {
    return (
        <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-amber-900 dark:text-amber-200 print:text-[9pt]">
            <span>Sold at {shop.name}</span>
            <button
                type="button"
                onClick={() => {
                    onToggle(shop.host);
                    focusHeading();
                }}
                className="rounded-full bg-white px-2 py-0.5 font-medium text-amber-900 ring-1 ring-amber-300 hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 dark:bg-amber-950 dark:text-amber-100 dark:ring-amber-500/40 print:hidden"
                data-test="shopping-list-unskip"
            >
                Go to {shop.name} too
            </button>
        </p>
    );
}

function ItemDetails({ pack, deal }: { pack: string | null; deal: string | null }): ReactElement | null {
    if (pack === null && deal === null) {
        return null;
    }

    return (
        <p className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-zinc-500 dark:text-zinc-400 print:text-[9pt] print:text-zinc-700">
            {pack !== null && <span className="tabular-nums">{pack}</span>}
            {deal !== null && <span className="rounded-full bg-savings/10 px-1.5 py-px font-medium text-savings-strong print:bg-transparent print:p-0 print:font-semibold print:text-black">{deal}</span>}
        </p>
    );
}
