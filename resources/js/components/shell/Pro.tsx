import { SparklesIcon } from '@heroicons/react/16/solid';
import { Link, usePage } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';

/** The frosted card with the brand gradient that every Pro offer uses. */
export const proCardClass = '@container rounded-2xl bg-linear-to-r from-brand/5 via-white/40 to-violet-500/5 p-4 shadow-sm ring-1 ring-brand/15 backdrop-blur-md dark:from-brand/10 dark:via-zinc-900/60 dark:to-violet-500/10 dark:shadow-none dark:ring-white/10';

export const proButtonClass = 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-linear-to-r from-pro to-pro-end py-2 pr-3.5 pl-3 text-sm font-medium text-white shadow-sm hover:brightness-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:shadow-none';

/** The Pro mark: the same gradient as every Pro button, so a Pro feature reads as one family. */
export function ProBadge({ className }: { className?: string | undefined }): ReactElement {
    return (
        <span className={cn('inline-flex shrink-0 items-center gap-1 rounded-full bg-linear-to-r from-pro to-pro-end py-0.5 pr-2 pl-1.5 text-xs font-semibold text-white', className)}>
            <SparklesIcon className="size-3 shrink-0" aria-hidden="true" />
            Pro
        </span>
    );
}

/**
 * One sentence on what Pro adds here, and a way to get it. An `upsell` hint
 * exists only to sell, so it hides when nothing can be bought; a limit hint
 * keeps its explanation and drops the button. A Pro account sees none.
 */
export function ProHint({ children, upsell = false, className, 'data-test': test = 'pro-hint' }: {
    children: ReactNode;
    upsell?: boolean | undefined;
    className?: string | undefined;
    'data-test'?: string | undefined;
}): ReactElement | null {
    const pitch = usePage().props.proPitch ?? null;

    if (pitch === null || (upsell && ! pitch.canBuy)) {
        return null;
    }

    return (
        <div className={cn(proCardClass, className)} data-test={test}>
            <div className="flex flex-col gap-3 @xl:flex-row @xl:items-center @xl:justify-between @xl:gap-6">
                <div className="flex min-w-0 flex-col gap-2 @md:flex-row @md:items-start @md:gap-3">
                    <ProBadge className="self-start @md:mt-px" />
                    <p className="text-base text-pretty text-ink sm:text-sm dark:text-zinc-100">{children}</p>
                </div>
                {pitch.canBuy && (
                    <Link href={route('app.pro')} className={cn(proButtonClass, 'self-start @xl:self-auto')}>
                        <SparklesIcon className="size-4 shrink-0" aria-hidden="true" />
                        {pitch.buttonLabel}
                    </Link>
                )}
            </div>
        </div>
    );
}
