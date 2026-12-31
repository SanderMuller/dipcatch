import { CalendarDaysIcon, TagIcon } from '@heroicons/react/16/solid';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { Tooltip } from '@/components/ui/Tooltip';
import { cn } from '@/lib/cn';
import { getJson, isAborted } from '@/lib/http';
import { route } from '@/lib/routes';
import type { CardDetails } from '@/types/product';
import type { Stock } from '@/types/shop';
import { ProductThumb } from './ProductThumb';

/** Long enough that a pointer passing over the cards loads nothing. */
const HOVER_DELAY_MS = 80;

const heading = 'text-xs font-medium text-zinc-500 dark:text-zinc-400';

const strong = 'font-medium text-zinc-950 dark:text-white';

/**
 * The hover panel of a card. It loads when it first opens, so a page of cards
 * does not carry every shop of every product. A visual extra, hidden from
 * screen readers: the card states its discount itself and the product page
 * holds the rest. When loading fails nothing shows, and the next hover tries
 * again.
 */
export function CardDetailsTooltip({ productId, children }: { productId: string; children: ReactNode }): ReactElement {
    const [details, setDetails] = useState<CardDetails | null>(null);
    const loading = useRef<AbortController | null>(null);

    useEffect(() => (): void => {
        loading.current?.abort();
    }, []);

    const load = async (): Promise<void> => {
        const controller = new AbortController();
        loading.current = controller;

        await new Promise((resolve) => {
            window.setTimeout(resolve, HOVER_DELAY_MS);
        });

        if (controller.signal.aborted) {
            return;
        }

        try {
            setDetails(await getJson<CardDetails>(route('app.products.card-details', { product: productId }), controller.signal));
        } catch (error) {
            // Offline, or the pointer left before the answer came.
            if (! isAborted(error)) {
                console.warn('The product panel did not load', error);
            }
        }
    };

    return (
        <Tooltip
            decorative
            side="right"
            alignStart
            className="contents"
            panelClassName={cn('rounded-xl bg-white p-4 shadow-lg ring-1 ring-zinc-950/10 dark:bg-zinc-900 dark:shadow-none dark:ring-white/10', { 'pointer-events-none opacity-0': details === null })}
            content={details === null ? null : <Panel details={details} />}
            onOpen={() => {
                if (details === null) {
                    void load();
                }
            }}
            onClose={() => {
                loading.current?.abort();
            }}
        >
            {children}
        </Tooltip>
    );
}

function Panel({ details }: { details: CardDetails }): ReactElement {
    const { drop, deals, upcoming, shops } = details;

    return (
        <div className="w-84 divide-y divide-zinc-950/5 text-left font-normal text-zinc-700 dark:divide-white/10 dark:text-zinc-300" data-test="product-card-details">
            <div className="flex items-center gap-3 pb-3">
                <ProductThumb src={details.image} size="size-11" />
                <div className="min-w-0">
                    <p className="line-clamp-2 text-sm font-medium text-balance text-zinc-950 dark:text-white">{details.title}</p>
                    <p className="text-xs text-zinc-500 tabular-nums dark:text-zinc-400">{details.headline}</p>
                </div>
            </div>

            <div className="space-y-2 py-3">
                <p className={heading}>Discount now</p>
                {drop !== null && (
                    <div className="flex items-start gap-2.5" data-test="details-drop">
                        <span className="shrink-0 rounded-md bg-orange-100 px-1.5 py-0.5 text-xs font-semibold text-orange-700 tabular-nums dark:bg-orange-500/15 dark:text-orange-300">−{drop.percent}%</span>
                        <div className="min-w-0 text-sm">
                            <p className={strong}>{drop.title} <span className="font-normal text-zinc-500 dark:text-zinc-400">· {drop.since}</span></p>
                            <p className="text-zinc-500 tabular-nums dark:text-zinc-400">
                                {drop.was !== null && <del className="decoration-1">{drop.was}</del>}
                                {drop.now !== null && ` → ${drop.now}`}
                                {drop.sentence}
                            </p>
                        </div>
                    </div>
                )}
                {deals.map((deal) => (
                    <DealLine key={deal.shop + deal.text} deal={deal} test="details-deal">
                        <span className="flex shrink-0 items-center gap-1 rounded-md bg-amber-100 py-0.5 pr-1.5 pl-1 text-xs font-medium text-amber-800 dark:bg-amber-400/15 dark:text-amber-300"><TagIcon className="size-3.5 shrink-0" aria-hidden="true" />Deal</span>
                    </DealLine>
                ))}
                {drop === null && deals.length === 0 && <p className="text-sm text-zinc-500 dark:text-zinc-400">No discount right now.</p>}
            </div>

            {/* Its own section: "Discount now" is what a shopper can have today. */}
            {upcoming.length > 0 && (
                <div className="space-y-2 py-3" data-test="details-upcoming">
                    <p className={heading}>Upcoming</p>
                    {upcoming.map((deal) => (
                        <DealLine key={deal.shop + deal.text} deal={deal}>
                            <span className="flex shrink-0 items-center gap-1 rounded-md bg-blue-100 py-0.5 pr-1.5 pl-1 text-xs font-medium text-blue-800 dark:bg-blue-400/15 dark:text-blue-300"><CalendarDaysIcon className="size-3.5 shrink-0" aria-hidden="true" />Soon</span>
                        </DealLine>
                    ))}
                </div>
            )}

            {shops.length > 0 && (
                <div className="space-y-2 pt-3">
                    <p className={heading}>{shops.length} {shops.length === 1 ? 'shop' : 'shops'}</p>
                    <ul role="list" className="space-y-2">
                        {shops.map((shop, index) => <ShopLine key={`${shop.host}-${String(index)}`} shop={shop} />)}
                    </ul>
                </div>
            )}
        </div>
    );
}

function DealLine({ deal, children, test }: { deal: { shop: string; text: string }; children: ReactNode; test?: string }): ReactElement {
    return (
        <div className="flex items-start gap-2.5 text-sm" data-test={test}>
            {children}
            <p className="min-w-0 text-pretty"><span className={strong}>{deal.shop}</span> <span className="text-zinc-500 dark:text-zinc-400">· {deal.text}</span></p>
        </div>
    );
}

const STOCK_DOT: Record<Stock, string> = { in: 'bg-emerald-500', out: 'bg-amber-500', unknown: 'bg-zinc-400' };

function ShopLine({ shop }: { shop: CardDetails['shops'][number] }): ReactElement {
    return (
        <li className="flex items-start justify-between gap-3 text-sm">
            <div className="flex min-w-0 items-start gap-2">
                <img src={shop.favicon} alt="" loading="lazy" className="mt-0.5 size-4 shrink-0 rounded-sm" />
                <div className="min-w-0">
                    <p className="flex items-center gap-1.5">
                        <span className={cn('truncate', { [strong]: shop.isHeadline })}>{shop.name}</span>
                        {shop.isBestValue && <span className="shrink-0 rounded-sm bg-emerald-50 px-1 text-[0.6875rem] font-medium text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300">Best value</span>}
                    </p>
                    <p className="flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                        <span className={cn('size-1.5 shrink-0 rounded-full', STOCK_DOT[shop.stock])} />
                        {shop.stockText}{shop.readAgo !== null && ` · ${shop.readAgo}`}
                    </p>
                </div>
            </div>
            <div className="shrink-0 text-right tabular-nums">
                {shop.linkOnly
                    ? <p className="text-zinc-500 dark:text-zinc-400">Link only</p>
                    : (
                        <>
                            {shop.unitPrice !== null && <p className={cn({ [strong]: shop.isHeadline })}>{shop.unitPrice}</p>}
                            <p className={cn({ 'text-xs text-zinc-500 dark:text-zinc-400': shop.unitPrice !== null, [strong]: shop.unitPrice === null && shop.isHeadline })}>{shop.pack}</p>
                        </>
                    )}
            </div>
        </li>
    );
}
