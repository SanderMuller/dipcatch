import { ArrowRightIcon, BuildingStorefrontIcon, TruckIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { HostTooltip, ShopName } from '@/components/shop/ShopName';
import type { IconType } from '@/components/ui/Button';
import { route } from '@/lib/routes';
import type { ShoppingTrip } from '@/types/dashboard';
import { SectionHeading } from './SectionHeading';

/** The shops where several products are cheapest right now. */
export function ShoppingTrips({ trips }: { trips: ShoppingTrip[] }): ReactElement | null {
    if (trips.length === 0) {
        return null;
    }

    return (
        <section data-test="shopping-trips">
            <SectionHeading size="xl" title="Where to shop this week" text="Shops where several of your products are cheapest and worth buying now, and at least one is on offer." />
            <TripGroup trips={trips.filter((trip) => trip.hasStore)} icon={BuildingStorefrontIcon} label="Shops with a store" note="Go there, or order online where the shop delivers." />
            <TripGroup trips={trips.filter((trip) => ! trip.hasStore)} icon={TruckIcon} label="Online only" />
        </section>
    );
}

function TripGroup({ trips, icon: Icon, label, note }: { trips: ShoppingTrip[]; icon: IconType; label: string; note?: string | undefined }): ReactElement | null {
    if (trips.length === 0) {
        return null;
    }

    return (
        <div className="mt-5">
            <div className="flex flex-wrap items-baseline gap-x-2 text-xs text-zinc-500 dark:text-zinc-400">
                <h3 className="inline-flex items-center gap-1.5 self-center font-semibold tracking-wide uppercase">
                    <Icon className="size-4" aria-hidden="true" />
                    {label}
                </h3>
                {note !== undefined && <p>{note}</p>}
            </div>
            {/* Laid out by the column's width: from lg up the sidebar narrows it. */}
            <ul role="list" className="@container mt-2 divide-y divide-ink/5 rounded-2xl bg-paper shadow-xs ring-1 ring-line dark:divide-white/10">
                {trips.map((trip) => <Trip key={trip.shop.host} trip={trip} />)}
            </ul>
        </div>
    );
}

function Trip({ trip }: { trip: ShoppingTrip }): ReactElement {
    const { shop, count, products } = trip;

    return (
        <li className="flex flex-col gap-3 px-4 py-3.5 @3xl:flex-row @3xl:items-center @3xl:gap-5" data-test="shopping-trip">
            <div className="min-w-0 @3xl:w-44 @3xl:shrink-0">
                <HostTooltip shop={shop}>
                    <Link href={route('app.products.index', {}, { shop: shop.host, bestBuy: 'true' })} className="inline-flex max-w-full min-w-0 items-center font-semibold underline-offset-4 hover:underline"><ShopName shop={shop} /></Link>
                </HostTooltip>
                <p className="text-sm text-zinc-500 dark:text-zinc-400">{count} {count === 1 ? 'best buy' : 'best buys'}</p>
            </div>
            <div className="flex min-w-0 flex-1 items-center gap-3">
                <div className="flex shrink-0 -space-x-3">
                    {products.map((product) => (
                        <Link prefetch key={product.id} href={route('app.products.show', { product: product.id })} title={product.title} className="rounded-xl ring-2 ring-paper">
                            <ProductThumb src={product.image} size="size-10" />
                            <span className="sr-only">{product.title}</span>
                        </Link>
                    ))}
                </div>
                {count > products.length && <span className="text-sm text-zinc-500 dark:text-zinc-400">and {count - products.length} more</span>}
            </div>
            <div className="flex shrink-0 items-center gap-3">
                {trip.atAlert > 0 && <TripBadge host={shop.host} text={`${trip.atAlert} at alert price`} data-test="trip-at-alert" />}
                {trip.onOffer > 0 && <TripBadge host={shop.host} text={`${trip.onOffer} on offer`} data-test="trip-on-offer" />}
                <Link href={route('app.products.index', {}, { shop: shop.host })} className="inline-flex items-center gap-1 text-sm font-medium text-brand">Everything at {shop.name} <ArrowRightIcon className="size-4" aria-hidden="true" /></Link>
            </div>
        </li>
    );
}

/** Opens best buys and discounted: the same products the badge counts, not every deal at the shop. */
function TripBadge({ host, text, ...attributes }: { host: string; text: string; 'data-test': string }): ReactElement {
    return (
        <Link {...attributes} href={route('app.products.index', {}, { shop: host, bestBuy: 'true', discounted: 'true' })} className="rounded-full bg-savings/10 px-2 py-0.5 text-xs font-semibold text-savings-strong hover:bg-savings/20">{text}</Link>
    );
}
