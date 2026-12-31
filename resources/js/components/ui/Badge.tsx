import type { HTMLAttributes, ReactElement } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';

export type BadgeColor = 'zinc' | 'red' | 'amber' | 'green' | 'emerald' | 'sky' | 'blue';

const COLORS: Record<BadgeColor, string> = {
    zinc: 'bg-zinc-400/15 text-zinc-700 dark:bg-zinc-400/40 dark:text-zinc-200',
    red: 'bg-red-400/20 text-red-700 dark:bg-red-400/40 dark:text-red-200',
    amber: 'bg-amber-400/25 text-amber-800 dark:bg-amber-400/40 dark:text-amber-200',
    green: 'bg-green-400/20 text-green-800 dark:bg-green-400/40 dark:text-green-200',
    emerald: 'bg-emerald-400/20 text-emerald-800 dark:bg-emerald-400/40 dark:text-emerald-200',
    sky: 'bg-sky-400/20 text-sky-800 dark:bg-sky-400/40 dark:text-sky-200',
    blue: 'bg-blue-400/20 text-blue-800 dark:bg-blue-400/40 dark:text-blue-200',
};

type Props = HTMLAttributes<HTMLSpanElement> & {
    color?: BadgeColor | undefined;
    size?: 'base' | 'sm' | undefined;
    icon?: IconType | undefined;
};

export function Badge({ color = 'zinc', size = 'base', icon: Icon, className, children, ...attributes }: Props): ReactElement {
    return (
        <span
            {...attributes}
            className={cn(
                'inline-flex items-center gap-1 rounded-md font-medium whitespace-nowrap',
                size === 'sm' ? 'px-1.5 py-0.5 text-xs' : 'px-2 py-1 text-sm',
                COLORS[color],
                className,
            )}
        >
            {Icon && <Icon className="size-3.5 shrink-0" aria-hidden="true" />}
            {children}
        </span>
    );
}
