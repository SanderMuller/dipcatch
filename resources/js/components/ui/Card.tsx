import type { ComponentProps, ReactElement } from 'react';
import { cn } from '@/lib/cn';

/** Translucent white with a hairline ring, as on the marketing site's warm canvas. */
export function Card({ className, ...attributes }: ComponentProps<'div'>): ReactElement {
    return <div data-card="" {...attributes} className={cn('rounded-2xl bg-white/80 p-5 ring-1 ring-zinc-200 backdrop-blur-xs ring-inset dark:bg-zinc-900/60 dark:ring-zinc-800', className)} />;
}

export function Separator({ className }: { className?: string | undefined }): ReactElement {
    return <div role="none" className={cn('h-px w-full bg-zinc-800/15 dark:bg-white/20', className)} />;
}

export function Skeleton({ className }: { className?: string | undefined }): ReactElement {
    return <div className={cn('animate-pulse rounded-md bg-zinc-400/20', className)} />;
}
