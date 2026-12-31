import { CalendarDaysIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { Badge } from '@/components/ui/Badge';
import { cn } from '@/lib/cn';
import type { ShopDeal as ShopDealData } from '@/types/generated';

const small = 'text-base text-zinc-500 sm:text-sm dark:text-zinc-400';

/** The deal box: a bundle, a promotion window and the check of a claimed regular price. */
export function ShopDeal({ deal, className }: { deal: ShopDealData | null; className?: string | undefined }): ReactElement | null {
    if (deal === null) {
        return null;
    }

    const { upcoming, bundle, deadline, source, check } = deal;

    return (
        <div className={cn(
            'space-y-2 rounded-lg p-3 whitespace-normal ring-1',
            upcoming === null ? 'bg-amber-50/70 ring-amber-900/10 dark:bg-amber-950/25 dark:ring-amber-200/10' : 'bg-blue-50/70 ring-blue-900/10 dark:bg-blue-950/25 dark:ring-blue-200/10',
            className,
        )}>
            {upcoming !== null && <UpcomingDeal upcoming={upcoming} />}
            {bundle !== null && (
                <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <Badge size="sm" color="amber">Deal</Badge>
                    <p className="text-base font-medium text-zinc-900 tabular-nums sm:text-sm dark:text-zinc-100">{bundle.terms}</p>
                    {bundle.regular !== null && <p className={small}>Normal price: <del title="Regular price">{bundle.regular}</del> each</p>}
                    {deadline !== null && <p className={small}>{deadline}</p>}
                </div>
            )}
            {bundle === null && deadline !== null && <p className={small}>{deadline}</p>}
            {source !== null && (
                <div className={cn({ 'border-t border-amber-900/10 pt-2 dark:border-amber-200/10': bundle !== null })}>
                    <p className={small}>
                        <span className="font-medium text-zinc-700 dark:text-zinc-300">{source.quote === null ? 'Offer period:' : 'Shop page:'}</span>{' '}
                        {source.quote !== null && <q>{source.quote}</q>}
                        {source.quote !== null && source.deadline !== null && ' · '}
                        {source.deadline}
                    </p>
                </div>
            )}
            {check !== null && (
                <p
                    className={cn('text-base text-zinc-600 tabular-nums sm:text-sm dark:text-zinc-300', { 'border-t border-amber-900/10 pt-2 dark:border-amber-200/10': bundle !== null || source !== null || deadline !== null || upcoming !== null })}
                    data-test="discount-check"
                >
                    {check}
                </p>
            )}
        </div>
    );
}

/** What it gives, at which shop and when, so it cannot be read as today's price. */
function UpcomingDeal({ upcoming }: { upcoming: NonNullable<ShopDealData['upcoming']> }): ReactElement {
    return (
        <>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-blue-700 dark:text-blue-300">
                <CalendarDaysIcon className="size-4" aria-hidden="true" />
                <Badge size="sm" color="blue">Upcoming deal</Badge>
            </div>
            <p className="text-base font-medium text-zinc-900 sm:text-sm dark:text-zinc-100" data-test="upcoming-deal-terms">
                {upcoming.terms} <span className="font-normal text-zinc-500 dark:text-zinc-400">{upcoming.at}</span>
            </p>
            {upcoming.unitPrice !== null && (
                <p className="flex flex-wrap items-baseline gap-x-2 text-base text-zinc-700 tabular-nums sm:text-sm dark:text-zinc-300" data-test="deal-unit-price">
                    <span>{upcoming.unitPrice.text}</span>
                    {upcoming.unitPrice.estimated && <Badge size="sm" data-test="deal-unit-price-estimated">estimated</Badge>}
                </p>
            )}
            {/* Not struck through: until the deal starts this is what a shopper pays. */}
            {upcoming.untilThen !== null && <p className={small}>{upcoming.untilThen}</p>}
            <p className={cn(small, 'tabular-nums')}>{upcoming.period}</p>
        </>
    );
}
