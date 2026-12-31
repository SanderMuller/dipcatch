import { ArrowTopRightOnSquareIcon } from '@heroicons/react/16/solid';
import type { ReactElement, ReactNode } from 'react';
import { Tooltip } from '@/components/ui/Tooltip';
import { cn } from '@/lib/cn';
import type { ShopLink as ShopLinkData, ShopName as ShopNameData } from '@/types/generated';

/** A shop by its name, with its favicon. */
export function ShopName({ shop, favicon = true, className }: { shop: ShopNameData; favicon?: boolean | undefined; className?: string | undefined }): ReactElement {
    return (
        <span className={cn('inline-flex max-w-full min-w-0 items-center gap-1.5', className)}>
            {favicon && <img src={shop.favicon} alt="" loading="lazy" className="size-4 flex-none rounded" />}
            <span className="truncate">{shop.name}</span>
        </span>
    );
}

/** The host of a shop shown by its name, as a tooltip on the link or button around it. */
export function HostTooltip({ shop, children }: { shop: ShopNameData; children: ReactElement }): ReactElement {
    if (shop.name === shop.host) {
        return children;
    }

    return <Tooltip content={shop.host} className="inline-flex max-w-full min-w-0">{children}</Tooltip>;
}

/** Links out to the shop's page. */
export function ShopLink({ shop, className, tooltip = true }: { shop: ShopLinkData; className?: string | undefined; tooltip?: boolean | undefined }): ReactElement {
    const link = (
        <a href={shop.href} target="_blank" rel={shop.rel} className={cn('inline-flex max-w-full min-w-0 items-center underline-offset-4 hover:underline', className)}>
            <ShopName shop={shop} />
        </a>
    );

    return tooltip ? <HostTooltip shop={shop}>{link}</HostTooltip> : link;
}

export function OpenPageLink({ shop, className, 'data-test': test }: { shop: ShopLinkData; className?: string | undefined; 'data-test'?: string | undefined }): ReactElement {
    return (
        <a data-test={test} href={shop.href} target="_blank" rel={shop.rel} className={cn('inline-flex items-center gap-1 text-sm font-medium text-zinc-700 underline decoration-zinc-400 underline-offset-4 hover:text-brand dark:text-zinc-300', className)}>
            Open the page on {shop.name}
            <ArrowTopRightOnSquareIcon className="size-4" aria-hidden="true" />
        </a>
    );
}

/** The shop behind a price in a row: its name, a link out, and how long its offer lasts. */
export function ShopRowLink({ shop, deadline }: { shop: ShopLinkData; deadline?: ReactNode }): ReactElement {
    return (
        <div className="flex max-w-xs flex-wrap items-center gap-x-1 text-xs whitespace-normal text-zinc-500 dark:text-zinc-400">
            <ShopLink shop={shop} tooltip={false} />
            {deadline !== undefined && deadline !== null && <span> · {deadline}</span>}
        </div>
    );
}
