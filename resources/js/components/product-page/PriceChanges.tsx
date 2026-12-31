import { ArchiveBoxXMarkIcon, BellIcon, CheckCircleIcon, ChevronDownIcon, ChevronUpIcon, ClockIcon, ShieldCheckIcon } from '@heroicons/react/16/solid';
import { useEffect, useState } from 'react';
import type { ReactElement } from 'react';
import { ProHint } from '@/components/shell/Pro';
import { Button } from '@/components/ui/Button';
import type { IconType } from '@/components/ui/Button';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Spinner } from '@/components/ui/Spinner';
import { cn } from '@/lib/cn';
import { showRequestError } from '@/lib/failures';
import { getJson } from '@/lib/http';
import { route } from '@/lib/routes';
import type { PriceChange, PriceHistory } from '@/types/product-page';

const PAGE = 10;

const small = 'text-base text-zinc-500 sm:text-sm dark:text-zinc-400';

const ICONS: Record<NonNullable<PriceChange['action']>['icon'], IconType> = {
    'shield-check': ShieldCheckIcon,
    'bell': BellIcon,
    'check-circle': CheckCircleIcon,
    'archive-box-x-mark': ArchiveBoxXMarkIcon,
    'clock': ClockIcon,
};

/**
 * The lowest-price changes under the chart, and what DipCatch did about each.
 * Pro only: `offer` sells it. Collapsed until opened, and only then loaded.
 */
export function PriceChanges({ productId, history, access }: { productId: string; history: PriceHistory; access: 'list' | 'offer' }): ReactElement {
    const [open, setOpen] = useState(false);

    return (
        <div className="mt-6 border-t border-line pt-4" data-test="price-changes">
            <Button
                size="sm"
                variant="subtle"
                className="-ms-3"
                iconTrailing={open ? ChevronUpIcon : ChevronDownIcon}
                aria-controls="price-changes-list"
                aria-expanded={open}
                onClick={() => {
                    setOpen(! open);
                }}
            >
                {open ? 'Hide price changes' : 'Show price changes'}
            </Button>
            <div id="price-changes-list" className="mt-3" hidden={! open}>
                {open && access === 'list' && <FocusRegion><ChangeList productId={productId} history={history} /></FocusRegion>}
                {open && access === 'offer' && <ProHint upsell data-test="price-changes-pro">See every change of the lowest price, and what DipCatch did about each one: price alerts, and wrong prices it caught.</ProHint>}
            </div>
        </div>
    );
}

type Page = { rows: PriceChange[]; hasMore: boolean };

function ChangeList({ productId, history }: { productId: string; history: PriceHistory }): ReactElement {
    const [limit, setLimit] = useState(PAGE);
    const [page, setPage] = useState<Page | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();
        setFailed(false);

        getJson<Page>(route('app.products.price-changes', { product: productId }, { range: history.range, limit }), abort.signal)
            .then(setPage)
            .catch((error: unknown) => {
                if (! abort.signal.aborted) {
                    setFailed(true);
                    showRequestError(error);
                }
            });

        return (): void => {
            abort.abort();
        };
        // Another history, as after a shop was removed, has other changes too.
    }, [productId, history, limit, attempt]);

    if (failed) {
        return (
            <p className={small}>
                The price changes could not be loaded.{' '}
                <button type="button" className="font-medium text-zinc-900 underline underline-offset-4 dark:text-white" onClick={() => {
                    setAttempt(attempt + 1);
                }}>Try again</button>
            </p>
        );
    }

    if (page === null) {
        return <p className={cn('flex items-center gap-2', small)} role="status"><Spinner className="size-4" /> Loading price changes…</p>;
    }

    if (page.rows.length === 0) {
        return <p className={small}>No price changes in this period.</p>;
    }

    return (
        <>
            <ol role="list" className="divide-y divide-line">
                {page.rows.map((row, index) => <ChangeRow key={`${row.at}-${index}`} row={row} />)}
            </ol>
            {page.hasMore && (
                <Button size="sm" variant="subtle" className="mt-2 -ms-3" onClick={() => {
                    setLimit(limit + PAGE);
                }}>Show more</Button>
            )}
        </>
    );
}

function ChangeRow({ row: { at, when, from, to, percent, shop, action } }: { row: PriceChange }): ReactElement {
    const Icon = action === null ? null : ICONS[action.icon];

    return (
        <li className="py-3">
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <p className="text-base font-medium tabular-nums sm:text-sm">
                    {from !== null && (
                        <>
                            <span className="text-zinc-500 dark:text-zinc-400">{from}</span>{' '}
                            <span aria-hidden="true" className="text-zinc-400">→</span>
                            <span className="sr-only">to</span>{' '}
                        </>
                    )}
                    {to}
                    {percent !== null && (
                        <span className={cn('ml-1 text-sm', percent < 0 ? 'text-savings-strong dark:text-savings' : 'text-zinc-500 dark:text-zinc-400')}>
                            {' '}{percent > 0 ? '+' : ''}{percent}%
                        </span>
                    )}
                </p>
                <time dateTime={at} className="text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{when}</time>
            </div>
            {shop !== null && <p className="text-sm text-zinc-500 dark:text-zinc-400">{shop}</p>}
            {action !== null && Icon !== null && (
                <p className={cn('mt-1 flex items-start gap-1.5 text-sm', action.caught ? 'text-ink dark:text-zinc-200' : 'text-zinc-600 dark:text-zinc-300')} data-test="price-change-action">
                    <Icon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>{action.text}</span>
                </p>
            )}
        </li>
    );
}
