import { ChevronRightIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { route } from '@/lib/routes';
import type { ProductTile } from '@/types/dashboard';

/** The list the rows sit in. */
export function ProductRows({ children }: { children: ReactNode }): ReactElement {
    return <ul role="list" className="mt-4 divide-y divide-ink/5 rounded-2xl bg-paper ring-1 ring-line dark:divide-white/10">{children}</ul>;
}

/** A product as a row that links to it as a whole. A link in `children` needs `relative z-10`. */
export function ProductRow({ product, picture, children }: { product: ProductTile; picture: ReactNode; children: ReactNode }): ReactElement {
    return (
        <li className="relative flex items-center gap-3 px-4 py-2.5 hover:bg-canvas/60 dark:hover:bg-white/5">
            {picture}
            <div className="min-w-0 flex-1">
                <Link prefetch href={route('app.products.show', { product: product.id })} className="block truncate font-medium after:absolute after:inset-0">{product.title}</Link>
                {children}
            </div>
            <ChevronRightIcon className="size-4 shrink-0 text-zinc-400" aria-hidden="true" />
        </li>
    );
}
