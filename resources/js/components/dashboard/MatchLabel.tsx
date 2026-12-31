import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';
import type { ShopMatch } from '@/types/dashboard';

const TONES: Record<ShopMatch['tone'], string> = {
    sure: 'bg-savings/10 text-savings-strong',
    likely: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
    unchecked: 'bg-zinc-950/5 text-zinc-600 dark:bg-white/10 dark:text-zinc-300',
};

export function MatchLabel({ match, className }: { match: ShopMatch | null; className?: string | undefined }): ReactElement | null {
    return match === null ? null : <span className={cn('shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', TONES[match.tone], className)}>{match.label}</span>;
}
