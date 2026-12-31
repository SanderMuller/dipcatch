import { ArrowRightIcon, XMarkIcon } from '@heroicons/react/16/solid';
import { ListBulletIcon } from '@heroicons/react/20/solid';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { Badge } from '@/components/ui/Badge';
import { Button, buttonClass } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Choice';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { menuItemClass, MenuSeparator } from '@/components/ui/Menu';
import { Popover, PopoverButton } from '@/components/ui/Popover';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import { withCrossedOff, withoutListed } from '@/lib/shoppingMenu';
import { besideOthers } from '@/lib/visits';
import type { ListMenuItem, ShoppingMenu } from '@/types/generated';
import type { SharedProps } from '@/types/shell';

/** The latest few only, so the menu stays the size of a menu. */
const KEPT = 8;

/** Asks again only for what can show the change: the menu, and the pages that say what is on the list. */
const quietly = { ...besideOthers, preserveScroll: true, preserveState: true, only: ['shoppingMenu', 'list', 'products', 'offersOnList', 'product'] };

/**
 * The list icon beside the bell: how much is left to buy, and the first few
 * items. Items crossed off here stay in it, struck through, so a mis-tap can
 * be undone where it happened; the next page starts without them.
 */
export function ShoppingListMenu({ menu }: { menu: ShoppingMenu }): ReactElement {
    const { component, url } = usePage();
    const page = component + url;
    const [crossed, setCrossed] = useState<{ page: string; items: ListMenuItem[] }>({ page, items: [] });
    const crossedHere = crossed.page === page ? crossed.items.filter((item) => menu.crossedIds.includes(item.id)) : [];
    const rows = [
        ...menu.items.map((item) => ({ item, isCrossedOff: false })),
        ...crossedHere.map((item) => ({ item, isCrossedOff: true })),
    ].sort((a, b) => a.item.listedAt - b.item.listedAt || a.item.id.localeCompare(b.item.id));
    const more = menu.openCount - menu.items.length;

    const toggle = (item: ListMenuItem, crossOff: boolean): void => {
        // An item put back leaves this list by itself, once `crossedIds` no
        // longer names it: until then its row stays where it is.
        if (crossOff) {
            // From the state, not from the rows: an item crossed off a moment
            // ago is not in `crossedIds` yet.
            setCrossed((before) => ({
                page,
                items: [...(before.page === page ? before.items : []).filter((kept) => kept.id !== item.id), item].slice(-KEPT),
            }));
        }

        router
            .optimistic<SharedProps>(({ shoppingMenu }) => shoppingMenu && { shoppingMenu: withCrossedOff(shoppingMenu, item, crossOff) })
            .patch(route('app.shopping-list.items.update', { product: item.id }), { crossed_off: crossOff }, quietly);
    };

    return (
        <Popover
            data-test="shopping-list-menu"
            className="max-h-[80vh] w-80 overflow-y-auto"
            trigger={(
                <PopoverButton id="shopping-list-trigger" className={buttonClass({ variant: 'ghost', size: 'sm' }, true)} aria-label={menu.openCount > 0 ? `Shopping list, ${menu.openCount} to buy` : 'Shopping list'}>
                    <ListBulletIcon className="size-5" aria-hidden="true" />
                    {menu.openCount > 0 && <Badge size="sm" className="absolute -end-1 -top-1" data-test="shopping-list-badge">{menu.openCount > 9 ? '9+' : menu.openCount}</Badge>}
                </PopoverButton>
            )}
        >
            {(close) => (
                <FocusRegion>
                    <p className="px-2 py-1.5 text-sm font-medium text-zinc-800 dark:text-white">Shopping list</p>
                    <MenuSeparator />
                    {menu.listedCount === 0 && (
                        <div className="px-3 py-6 text-center text-zinc-500 dark:text-white/70">
                            <p className="text-sm">Nothing on your list yet.</p>
                            <p className="text-xs">Add products from their page with Add to shopping list.</p>
                        </div>
                    )}
                    {menu.listedCount > 0 && menu.openCount === 0 && (
                        <p className={cn('px-3 text-center text-sm text-zinc-500 dark:text-white/70', rows.length === 0 ? 'py-6' : 'py-2')}>Everything is crossed off.</p>
                    )}
                    {rows.map(({ item, isCrossedOff }) => (
                        <div key={item.id} className="flex items-center gap-1 rounded-md" data-test="shopping-menu-item">
                            <Checkbox
                                className="ms-2"
                                checked={isCrossedOff}
                                onChange={(checked) => {
                                    toggle(item, checked);
                                }}
                                aria-label={isCrossedOff ? `Put ${item.title} back on the list` : `Cross off ${item.title}`}
                                data-test="shopping-menu-cross-off"
                            />
                            <Link
                                prefetch
                                href={route('app.products.show', { product: item.id })}
                                onClick={() => {
                                    close();
                                }}
                                className={cn(menuItemClass(), 'min-w-0 flex-1 gap-3 py-2 hover:bg-zinc-50 focus-visible:bg-zinc-50 dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600')}
                            >
                                <ProductThumb src={item.image} size="size-10" className={isCrossedOff ? 'opacity-50 grayscale' : undefined} />
                                <span className="grid min-w-0 gap-0.5">
                                    <span className={cn('truncate', { 'text-zinc-500 line-through': isCrossedOff })}>{item.title}</span>
                                    <span className="truncate text-xs font-normal text-zinc-500 dark:text-white/70">{item.detail}</span>
                                </span>
                            </Link>
                            <Button
                                size="xs"
                                variant="ghost"
                                icon={XMarkIcon}
                                className="me-1"
                                aria-label={`Remove ${item.title} from shopping list`}
                                data-test="shopping-menu-remove"
                                onClick={() => {
                                    router
                                        .optimistic<SharedProps>(({ shoppingMenu }) => shoppingMenu && { shoppingMenu: withoutListed(shoppingMenu, item.id) })
                                        .delete(route('app.shopping-list.items.destroy', { product: item.id }), quietly);
                                }}
                            />
                        </div>
                    ))}
                    {more > 0 && <p className="px-3 py-1 text-xs text-zinc-500 dark:text-white/70">and {more} more</p>}
                    <MenuSeparator />
                    <Link
                        prefetch
                        href={route('app.shopping-list')}
                        onClick={() => {
                            close();
                        }}
                        className={cn(menuItemClass(), 'hover:bg-zinc-50 focus-visible:bg-zinc-50 dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600')}
                        data-test="shopping-list-open"
                    >
                        Open shopping list
                        <ArrowRightIcon className="ms-auto size-4 text-zinc-400" aria-hidden="true" />
                    </Link>
                </FocusRegion>
            )}
        </Popover>
    );
}
