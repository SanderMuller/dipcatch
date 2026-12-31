import { CheckIcon, LightBulbIcon } from '@heroicons/react/16/solid';
import { router } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';

type Props = {
    productId: string;
    label: string;
    /** For a form that stores the category itself, on its own save. */
    onAccept?: (() => void) | undefined;
    onDeclined?: (() => void) | undefined;
    className?: string | undefined;
    'data-test'?: string | undefined;
};

/**
 * The category the AI suggested for a product it could not place on its own,
 * with a one-click accept and decline. A recessed well rather than a card: it
 * belongs to the field or the title it sits under.
 */
export function CategorySuggestion({ productId, label, onAccept, onDeclined, className, ...attributes }: Props): ReactElement {
    const options = { preserveScroll: true, preserveState: true };

    const accept = (): void => {
        if (onAccept !== undefined) {
            onAccept();

            return;
        }

        router.post(route('app.products.category-suggestion.accept', { product: productId }), {}, options);
    };

    const decline = (): void => {
        router.post(route('app.products.category-suggestion.decline', { product: productId }), {}, {
            ...options,
            onSuccess: () => {
                onDeclined?.();
            },
        });
    };

    return (
        <div {...attributes} className={cn('flex w-fit max-w-full flex-wrap items-center gap-x-4 gap-y-2 rounded-lg bg-zinc-950/2.5 px-3 py-2 ring-1 ring-zinc-950/5 dark:bg-white/5 dark:ring-white/10', className)}>
            <p className="flex min-w-0 flex-1 items-start gap-2 text-base/6 text-zinc-600 sm:text-sm/6 dark:text-zinc-300">
                <LightBulbIcon className="h-lh w-4 shrink-0 text-chart-line dark:text-chart" aria-hidden="true" />
                <span>Suggested category: <span className="font-medium text-zinc-900 dark:text-white">{label}</span></span>
            </p>
            <div className="flex shrink-0 items-center gap-1">
                <Button size="sm" variant="filled" icon={CheckIcon} onClick={accept}>Use it</Button>
                <Button size="sm" variant="ghost" onClick={decline}>Not this one</Button>
            </div>
        </div>
    );
}
