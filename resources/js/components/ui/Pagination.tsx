import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';

type Props = {
    page: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
    hrefFor: (page: number) => string;
    /** The props that differ between pages. */
    only: string[];
    className?: string | undefined;
};

/** Up to this many pages all have a link. */
const ALL_SHOWN = 13;

const AROUND = 3;

const linkClass = 'rounded-md text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:bg-white/20 dark:hover:text-white';

/** Where a list is, and links to its other pages. A narrow space shows previous and next only. */
export function Pagination({ page, lastPage, from, to, total, hrefFor, only, className }: Props): ReactElement {
    return (
        <div className={cn('@container flex items-center justify-between gap-3 border-t border-zinc-100 pt-3 dark:border-zinc-700', className)}>
            {from !== null && <div className="text-xs font-medium whitespace-nowrap text-zinc-500 dark:text-zinc-400">Showing {from} to {to} of {total} results</div>}

            {(lastPage > 1 || page > 1) && (
                <nav aria-label="Pagination" className="ms-auto flex items-center rounded-lg border border-zinc-200 bg-white p-px dark:border-white/10 dark:bg-white/10">
                    <Step label="Previous page" icon={ChevronLeftIcon} href={page > 1 ? hrefFor(Math.min(page - 1, lastPage)) : null} only={only} />
                    {pagesAround(page, lastPage).map((number, index) => number === null ? (
                        <span key={`gap-${index}`} className="hidden h-6 items-center px-1 text-xs text-zinc-500 dark:text-zinc-400 @[40rem]:flex">…</span>
                    ) : (
                        <Link
                            key={number}
                            href={hrefFor(number)}
                            only={only}
                            preserveScroll
                            preserveState
                            aria-label={`Page ${number}`}
                            aria-current={number === page ? 'page' : undefined}
                            className={cn('hidden h-6 items-center px-2 text-xs font-medium @[40rem]:flex', linkClass, { 'pointer-events-none text-zinc-800! dark:text-white!': number === page })}
                        >
                            {number}
                        </Link>
                    ))}
                    <Step label="Next page" icon={ChevronRightIcon} href={page < lastPage ? hrefFor(page + 1) : null} only={only} />
                </nav>
            )}
        </div>
    );
}

/** Every page while they fit; else the first and last two and those around this one, with a gap (null) for the rest. */
function pagesAround(page: number, lastPage: number): Array<number | null> {
    const shown = Array.from({ length: lastPage }, (_, index) => index + 1)
        .filter((number) => lastPage <= ALL_SHOWN || number <= 2 || number > lastPage - 2 || Math.abs(number - page) <= AROUND);

    return shown.flatMap((number, index) => number - (shown[index - 1] ?? 0) > 1 ? [null, number] : [number]);
}

function Step({ label, icon: Icon, href, only }: { label: string; icon: IconType; href: string | null; only: string[] }): ReactElement {
    const box = 'flex size-8 items-center justify-center sm:size-6';

    if (href === null) {
        return (
            <span role="link" aria-label={label} aria-disabled="true" className={cn(box, 'text-zinc-300 dark:text-zinc-500')}>
                <Icon className="size-4" aria-hidden="true" />
            </span>
        );
    }

    return (
        <Link href={href} only={only} preserveScroll preserveState aria-label={label} className={cn(box, linkClass)}>
            <Icon className="size-4" aria-hidden="true" />
        </Link>
    );
}
