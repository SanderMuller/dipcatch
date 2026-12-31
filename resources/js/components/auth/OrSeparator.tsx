import type { ReactElement } from 'react';
import { cn } from '@/lib/cn';

export function OrSeparator({ children, className }: { children: string; className?: string | undefined }): ReactElement {
    return (
        <div className={cn('relative', className)}>
            <div className="absolute inset-0 flex items-center">
                <div className="w-full border-t border-zinc-200 dark:border-zinc-700" />
            </div>
            <div className="relative flex justify-center text-xs uppercase">
                <span className="bg-white px-2 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">{children}</span>
            </div>
        </div>
    );
}
