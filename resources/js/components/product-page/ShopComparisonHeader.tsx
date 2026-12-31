import { ExclamationTriangleIcon, PlusIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, RefObject } from 'react';
import { AddShopPanel } from '@/components/shop/AddShopPanel';
import { ShopLimitNotice } from '@/components/shop/ShopLimitNotice';
import { ShopSuggestions } from '@/components/shop/ShopSuggestions';
import type { AcceptedSuggestion } from '@/components/shop/ShopSuggestions';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { Heading, Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import type { ShopSuggestionsData } from '@/types/add-shop';
import type { PageProduct, ProductPageProps, ShopComparison } from '@/types/product-page';

type Props = {
    product: PageProduct;
    shops: ShopComparison;
    suggestions: ShopSuggestionsData | undefined;
    /** How the address opened the page: with the form open, and a shop page to check in it. */
    arrival: ProductPageProps['addShop'];
    headingRef: RefObject<HTMLHeadingElement | null>;
};

/**
 * The heading of the shop table with the add-shop form behind its button. The
 * suggested shops show under the heading, and in the form once that is open.
 */
export function ShopComparisonHeader({ product, shops, suggestions, arrival, headingRef }: Props): ReactElement {
    const [open, setOpen] = useState(arrival.open || arrival.start !== null);
    const [start, setStart] = useState<AcceptedSuggestion | null>(arrival.start);
    const form = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (shops.canAdd || ! open) {
            return;
        }

        // The last shop the plan allows closes the form that had focus.
        if (document.activeElement === document.body) {
            headingRef.current?.focus();
        }

        // Or it opens by itself once a shop is removed.
        setOpen(false);
        setStart(null);
    }, [shops.canAdd, open, headingRef]);

    const heading = (
        <div>
            <Heading ref={headingRef} tabIndex={-1} size="lg" level={2} className="font-semibold! tracking-tight focus:outline-hidden">Shop comparison</Heading>
            <Text size="sm" className="mt-0.5 text-zinc-500">{shops.subheading}</Text>
        </div>
    );

    const accept = (suggestion: AcceptedSuggestion): void => {
        setStart(suggestion);
        setOpen(true);
        window.requestAnimationFrame(() => {
            form.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    };

    const hideWarning = (): void => {
        router.delete(route('app.products.gtin-warning.destroy', { product: product.id }), {
            only: ['shops'],
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                // The warning took its button with it.
                headingRef.current?.focus({ preventScroll: true });
            },
        });
    };

    return (
        <div className="w-full space-y-4">
            {shops.canAdd
                ? (
                    <div className="grid grid-cols-1 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                        <div className="min-w-0">
                            {heading}
                            {! open && (
                                <div className="pt-2">
                                    <ShopSuggestions productId={product.id} suggestions={suggestions} onAccept={accept} />
                                </div>
                            )}
                        </div>
                        <div className="flex items-center justify-end gap-3">
                            {/* Only while the form is open. Beside a closed button it read as a count of the suggestions below it rather than as the room left on the plan. */}
                            {open && shops.limit !== null && <Text size="sm" className="text-zinc-500">{product.shopCount} of {shops.limit} shops on your plan</Text>}
                            <AddShopButton
                                open={open}
                                onToggle={() => {
                                    setOpen(! open);
                                    setStart(null);
                                }}
                            />
                        </div>
                        {open && (
                            <div ref={form} id="add-shop-form" className="col-span-full">
                                <Card>
                                    <AddShopPanel
                                        product={{ id: product.id, title: product.title, currency: product.currency }}
                                        suggestions={suggestions}
                                        start={start}
                                        onAdded={() => {
                                            // Checked and added: a form that opens later starts empty.
                                            setStart(null);
                                        }}
                                    />
                                </Card>
                            </div>
                        )}
                    </div>
                )
                : (
                    <>
                        {heading}
                        {shops.limit !== null && <ShopLimitNotice limit={shops.limit} count={product.shopCount} />}
                    </>
                )}
            {/* Below the controls and directly above the rows it describes. */}
            {shops.gtinWarning !== null && (
                <Callout variant="warning" icon={ExclamationTriangleIcon} actions={<Button size="sm" onClick={hideWarning}>Hide warning</Button>} data-test="gtin-warning">
                    {shops.gtinWarning}
                </Callout>
            )}
        </div>
    );
}

/** Primary while closed, secondary once open: the form it reveals has its own primary action, and a page should only offer one. */
function AddShopButton({ open, onToggle }: { open: boolean; onToggle: () => void }): ReactElement {
    const Icon = open ? XMarkIcon : PlusIcon;

    return (
        <button
            type="button"
            onClick={onToggle}
            aria-expanded={open}
            aria-controls="add-shop-form"
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full py-2 ps-2 pe-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-800 dark:focus-visible:outline-white',
                open ? 'bg-zinc-100 text-zinc-800 ring-1 ring-zinc-300 dark:bg-white/10 dark:text-zinc-200 dark:ring-white/10' : 'bg-zinc-800 text-white shadow-sm dark:bg-white dark:text-zinc-900',
            )}
            data-test="add-shop-toggle"
        >
            <Icon className="size-5" aria-hidden="true" />
            {open ? 'Cancel' : 'Add a shop'}
        </button>
    );
}
