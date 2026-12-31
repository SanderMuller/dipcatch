import { ChevronRightIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';

export type Crumb = { label: string; href?: string | undefined };

/** The way back. The last one is the page being read. On a narrow screen the ones between give way first. */
export function Breadcrumbs({ items, className }: { items: readonly Crumb[]; className?: string | undefined }): ReactElement {
    return (
        <nav aria-label="Breadcrumb" className={className}>
            <ol className="flex min-w-0 items-center text-sm font-medium">
                {items.map((item, index) => {
                    const isLast = index === items.length - 1;

                    return (
                        <li key={item.label} className={cn('flex items-center', index === 0 && ! isLast ? 'shrink-0' : 'min-w-0', { 'shrink-999': index > 0 && ! isLast })}>
                            {item.href === undefined
                                ? <span className="truncate text-zinc-500 dark:text-white/80" aria-current={isLast ? 'page' : undefined}>{item.label}</span>
                                : <Link href={item.href} className="truncate text-zinc-800 decoration-zinc-800/20 underline-offset-4 hover:underline dark:text-white dark:decoration-white/20">{item.label}</Link>}
                            {! isLast && <ChevronRightIcon className="mx-1 size-4 shrink-0 text-zinc-300 dark:text-white/80" aria-hidden="true" />}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
