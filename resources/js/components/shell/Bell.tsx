import { BellIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { Badge } from '@/components/ui/Badge';
import { Button, buttonClass } from '@/components/ui/Button';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Popover, PopoverButton } from '@/components/ui/Popover';
import { menuItemClass, MenuSeparator } from '@/components/ui/Menu';
import { cn } from '@/lib/cn';
import { sendQuietly } from '@/lib/http';
import { route } from '@/lib/routes';
import type { AlertItem, Bell as BellData } from '@/types/generated';
import type { SharedProps } from '@/types/shell';

const small = 'text-xs text-zinc-500 dark:text-white/70';

/** The last alerts. The layout polls it, so a drop that fires while the page is open appears without a reload. */
export function Bell({ bell }: { bell: BellData }): ReactElement {
    return (
        <Popover
            className="max-h-[80vh] w-80 overflow-y-auto"
            trigger={(
                <PopoverButton className={buttonClass({ variant: 'ghost', size: 'sm' }, true)} aria-label={bell.unreadCount > 0 ? `Notifications, ${bell.unreadCount} unread` : 'Notifications'}>
                    <BellIcon className="size-5" aria-hidden="true" />
                    {bell.unreadCount > 0 && <Badge color="red" size="sm" className="absolute -end-1 -top-1" data-test="bell-badge">{bell.unreadCount > 9 ? '9+' : bell.unreadCount}</Badge>}
                </PopoverButton>
            )}
        >
            {(close) => (
                <FocusRegion>
                    <div className="flex items-center justify-between px-2 py-1.5">
                        <p className="text-sm font-medium text-zinc-800 dark:text-white">Notifications</p>
                        {bell.unreadCount > 0 && (
                            <Button
                                variant="ghost"
                                size="xs"
                                onClick={() => {
                                    router.optimistic<SharedProps>(({ bell: shown }) => shown && { bell: allRead(shown) }).post(route('app.alerts.read-all'), {}, { preserveScroll: true, preserveState: true, only: ['bell'] });
                                }}
                            >
                                Mark all read
                            </Button>
                        )}
                    </div>
                    <MenuSeparator />
                    {bell.items.map((item) => <AlertRow key={item.id} item={item} close={close} />)}
                    {bell.items.length === 0 && (
                        <div className="px-3 py-6 text-center">
                            <p className="text-sm text-zinc-500 dark:text-white/70">Nothing yet.</p>
                            <p className={small}>Price drops show up here as they happen.</p>
                        </div>
                    )}
                </FocusRegion>
            )}
        </Popover>
    );
}

function allRead(bell: BellData): BellData {
    return { unreadCount: 0, items: bell.items.map((item) => ({ ...item, unread: false })) };
}

function AlertRow({ item, close }: { item: AlertItem; close: () => void }): ReactElement {
    const open = (): void => {
        if (item.url === null) {
            router.post(route('app.alerts.read', { notification: item.id }), {}, { preserveScroll: true, preserveState: true, only: ['bell'] });

            return;
        }

        if (item.unread) {
            sendQuietly(route('app.alerts.read', { notification: item.id }));
        }

        close();
    };
    const classes = cn(menuItemClass(), 'h-auto items-start gap-3 py-2 hover:bg-zinc-50 focus-visible:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand dark:hover:bg-zinc-600 dark:focus-visible:bg-zinc-600');

    // An alert stores a whole address, of whichever page it was about.
    return item.url === null
        ? <button type="button" onClick={open} className={classes} data-test="bell-item"><AlertContent item={item} /></button>
        : <a href={item.url} onClick={open} className={classes} data-test="bell-item"><AlertContent item={item} /></a>;
}

function AlertContent({ item }: { item: AlertItem }): ReactElement {
    return (
        <>
            {item.hasProduct && <ProductThumb src={item.image} size="size-10" className="mt-0.5" />}
            <span className="grid min-w-0 gap-0.5">
                <span className="flex items-start gap-2">
                    {item.unread && <span className="mt-1.5 size-2 shrink-0 rounded-full bg-red-500"><span className="sr-only">Unread</span></span>}
                    <span className="text-sm font-medium text-zinc-800 dark:text-white">{item.title}</span>
                </span>
                {item.price === null
                    ? item.body !== null && <span className={small}>{item.body}</span>
                    : <AlertPrice item={item} />}
                {/* Shops DipCatch cannot read. Named, never priced. */}
                {item.alsoCheck !== null && <span className={small}>{item.alsoCheck}</span>}
                <span className={small}>{item.ago}</span>
            </span>
        </>
    );
}

/** Per unit first when the alert was measured per unit; a target-price alert leads with the pack price that fired. */
function AlertPrice({ item }: { item: AlertItem }): ReactElement {
    const beside = item.leadsWithUnit ? [] : [item.host, item.unitFigure];

    return (
        <>
            {item.leadsWithUnit && (
                <span className="text-xs font-medium text-zinc-700 dark:text-zinc-300" data-test="bell-unit-figure">
                    {[item.unitFigure, item.host].filter((part) => part !== null).join(' · ')}
                </span>
            )}
            <span className={small}>
                {item.pack}
                {item.regularPrice !== null && <del title="Regular price" className="ms-1 text-zinc-500 dark:text-white/70">{item.regularPrice}</del>}
                {beside.filter((part) => part !== null).map((part) => ` · ${part}`)}
            </span>
            {item.change !== null && <span className={small} data-test="bell-change">{item.change}</span>}
            {item.target !== null && <span className={small} data-test="bell-target">{item.target}</span>}
            {item.betterValue !== null && <span className={small} data-test="bell-better-value">{item.betterValue}</span>}
            {item.bundleLabel !== null && <span className={small}>{item.bundleLabel}</span>}
        </>
    );
}
