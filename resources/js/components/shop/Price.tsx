import { ArrowTrendingDownIcon, ArrowTrendingUpIcon, EqualsIcon, TrophyIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { Badge } from '@/components/ui/Badge';
import type { IconType } from '@/components/ui/Button';
import { Tooltip } from '@/components/ui/Tooltip';
import { cn } from '@/lib/cn';
import type { Freshness, PackLine as PackLineData, PriceVerdict as PriceVerdictData, ShopPrice as ShopPriceData, UnitPrice as UnitPriceData } from '@/types/generated';

/** A figure with something more to say about it: it takes focus, so a keyboard reaches the tooltip. */
const hintClass = 'cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

/** Pack money only. */
export function ShopPrice({ price, className }: { price: ShopPriceData | null; className?: string | undefined }): ReactElement {
    if (price === null) {
        // No dash pretending a price is missing: nothing was ever read here.
        return <Badge size="sm">Link only</Badge>;
    }

    return (
        <span className={cn('inline-flex flex-wrap items-baseline gap-x-2 tabular-nums', className)}>
            <span>{price.text}</span>
            {price.regular !== null && <del title="Regular price" className="font-normal text-zinc-500 decoration-1 dark:text-zinc-400">{price.regular}</del>}
        </span>
    );
}

/** What a shop costs per kilo, litre or piece, or why it takes no part in that comparison. */
export function UnitPrice({ unitPrice, hint }: { unitPrice: UnitPriceData | null; hint?: string | null | undefined }): ReactElement | null {
    if (unitPrice === null) {
        return null;
    }

    if (unitPrice.kind !== 'figure') {
        return <div className={cn('text-xs whitespace-normal', unitPrice.kind === 'warning' ? 'text-amber-700 dark:text-amber-500' : 'text-zinc-500')}>{unitPrice.text}</div>;
    }

    return (
        <span className="inline-flex flex-wrap items-baseline gap-x-2 tabular-nums">
            {hint === null || hint === undefined
                ? <span>{unitPrice.text}</span>
                // On the figure alone, so it does not cover the badge's own tooltip.
                : <Tooltip content={hint}><span tabIndex={0} className={hintClass} data-test="unit-price-hint">{unitPrice.text}</span></Tooltip>}
            {unitPrice.badge !== null && (
                <Tooltip content={unitPrice.badge.hint}>
                    <Badge size="sm" tabIndex={0} data-test={unitPrice.badge.test ?? undefined}>{unitPrice.badge.label}</Badge>
                </Tooltip>
            )}
        </span>
    );
}

/** `€21.99 for 800 pieces`, the estimate marker, and the deal terms unless a deal box beside it states them. */
export function PackLine({ line, bundle = true, marker = true, className }: { line: PackLineData; bundle?: boolean | undefined; marker?: boolean | undefined; className?: string | undefined }): ReactElement {
    return (
        <span className={cn('tabular-nums', className)} data-test="pack-line">
            {line.text}
            {marker && line.estimated && (
                <>
                    {' '}
                    <Tooltip content="No pack size on this page. Taken from the other shops on this product, which all agree.">
                        <Badge size="sm" tabIndex={0}>estimated</Badge>
                    </Tooltip>
                </>
            )}
            {line.aside !== null && <span data-test="pack-line-aside"> · {line.aside}</span>}
            {bundle && line.bundle !== null && <span> · {line.bundle}</span>}
        </span>
    );
}

const VERDICT_ICONS: Record<PriceVerdictData['icon'], IconType> = {
    'arrow-trending-down': ArrowTrendingDownIcon,
    'equals': EqualsIcon,
    'arrow-trending-up': ArrowTrendingUpIcon,
};

/** Nothing without a verdict: a new shop must not look broken. */
export function PriceVerdict({ verdict, range = true, className }: { verdict: PriceVerdictData | null; range?: boolean | undefined; className?: string | undefined }): ReactElement | null {
    if (verdict === null) {
        return null;
    }

    const badge = <Badge size="sm" color={verdict.color} icon={VERDICT_ICONS[verdict.icon]}>{verdict.label}</Badge>;

    return (
        <div className={cn('flex flex-wrap items-center gap-1.5', className)} data-test="price-verdict">
            {range && verdict.range !== null
                ? <Tooltip content={verdict.range}><span tabIndex={0} className={cn('inline-flex', hintClass)} data-test="price-verdict-range">{badge}</span></Tooltip>
                : badge}
            {verdict.lowestIn90Days && <Badge size="sm" color="blue" icon={TrophyIcon} data-test="lowest-in-90-days">Lowest in 90 days</Badge>}
        </div>
    );
}

/** How old the price beside this is, and whether it is still being read. */
export function ShopFreshness({ freshness, className }: { freshness: Freshness; className?: string | undefined }): ReactElement {
    const text = freshness.hint === null
        ? freshness.text
        : <Tooltip content={freshness.hint}><span tabIndex={0} className={hintClass} data-test="freshness-hint">{freshness.text}</span></Tooltip>;

    return <span className={cn(freshness.state === 'failing' ? 'text-amber-700 dark:text-amber-500' : 'text-zinc-500 dark:text-zinc-400', className)}>{text}</span>;
}
