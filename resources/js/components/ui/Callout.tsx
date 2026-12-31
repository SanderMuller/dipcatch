import type { HTMLAttributes, ReactElement, ReactNode, Ref } from 'react';
import { cn } from '@/lib/cn';
import type { IconType } from './Button';

export type CalloutVariant = 'secondary' | 'success' | 'warning' | 'danger';

const VARIANTS: Record<CalloutVariant, { box: string; icon: string; heading: string; text: string }> = {
    secondary: { box: 'bg-zinc-50 ring-zinc-200 dark:bg-white/10 dark:ring-white/10', icon: 'text-zinc-400 dark:text-zinc-300', heading: 'text-zinc-800 dark:text-zinc-100', text: 'text-zinc-600 dark:text-zinc-300' },
    success: { box: 'bg-green-50 ring-green-300 dark:bg-green-400/20 dark:ring-green-400', icon: 'text-green-600 dark:text-green-300', heading: 'text-green-700 dark:text-green-200', text: 'text-green-700 dark:text-green-300' },
    warning: { box: 'bg-amber-50 ring-amber-300 dark:bg-amber-400/20 dark:ring-amber-400', icon: 'text-amber-500 dark:text-amber-300', heading: 'text-amber-700 dark:text-amber-200', text: 'text-amber-700 dark:text-amber-300' },
    danger: { box: 'bg-red-50 ring-red-200 dark:bg-red-400/20 dark:ring-red-400', icon: 'text-red-500 dark:text-red-300', heading: 'text-red-700 dark:text-red-200', text: 'text-red-700 dark:text-red-300' },
};

type Props = Omit<HTMLAttributes<HTMLDivElement>, 'title'> & {
    variant?: CalloutVariant | undefined;
    icon?: IconType | undefined;
    heading?: ReactNode;
    /** Buttons under the text. */
    actions?: ReactNode;
    ref?: Ref<HTMLDivElement> | undefined;
};

export function Callout({ variant = 'secondary', icon: Icon, heading, actions, className, children, ...attributes }: Props): ReactElement {
    const look = VARIANTS[variant];

    return (
        <div {...attributes} className={cn('flex gap-2 rounded-xl p-3 ring-1 ring-inset', look.box, className)}>
            {Icon && <span className="flex h-5 items-center"><Icon className={cn('size-5 shrink-0', look.icon)} aria-hidden="true" /></span>}
            <div className="flex min-w-0 flex-1 flex-col gap-2">
                {heading !== undefined && heading !== null && <div className={cn('text-sm font-medium', look.heading)}>{heading}</div>}
                {children !== undefined && children !== null && <div className={cn('text-sm', look.text)}>{children}</div>}
                {actions !== undefined && actions !== null && <div className="flex flex-wrap gap-2 pt-1">{actions}</div>}
            </div>
        </div>
    );
}
