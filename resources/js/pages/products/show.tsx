import { CheckIcon, ListBulletIcon, PencilSquareIcon } from '@heroicons/react/16/solid';
import { InformationCircleIcon } from '@heroicons/react/24/outline';
import { router, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { AlertsCard } from '@/components/product-page/AlertsCard';
import { EditShopPanel } from '@/components/product-page/EditShopPanel';
import { PriceHistoryCard } from '@/components/product-page/PriceHistoryCard';
import { ProductSummary } from '@/components/product-page/ProductSummary';
import { AFTER_SHOP_CHANGE } from '@/components/product-page/reloads';
import { SharingDialog } from '@/components/product-page/SharingDialog';
import { ShopComparisonHeader } from '@/components/product-page/ShopComparisonHeader';
import { ShopTable, shopActionsId } from '@/components/product-page/ShopTable';
import { StatusPills } from '@/components/product-page/StatusPills';
import { Breadcrumbs } from '@/components/ui/Breadcrumbs';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Card } from '@/components/ui/Card';
import { timedRequest } from '@/lib/failures';
import { route } from '@/lib/routes';
import type { PageProduct, ProductPageProps, ShopRow } from '@/types/product-page';

const inPlace = { preserveScroll: true, preserveState: true };

export default function ProductShow({ product, sharing, alerts, shops, history, addShop, shopSuggestions, packSizePrompt }: ProductPageProps): ReactElement {
    const [sharingOpen, setSharingOpen] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const [editing, setEditing] = useState<{ id: string; focus: 'link' | 'size'; times: number } | null>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const edited = shops.rows.find((shop) => shop.id === editing?.id);

    useCategoryPoll(product.categorising);
    useForgetSuggestion(addShop.start !== null);

    const edit = (shop: ShopRow, focus: 'link' | 'size'): void => {
        setMessage(null);
        setEditing({ id: shop.id, focus, times: (editing?.times ?? 0) + 1 });
    };

    const closePanel = (): void => {
        if (editing !== null) {
            document.getElementById(shopActionsId(editing))?.focus();
        }

        setEditing(null);
    };

    const remove = (shop: ShopRow): void => {
        if (! window.confirm('Remove this shop?')) {
            return;
        }

        router.delete(route('app.products.shops.destroy', { product: product.id, shop: shop.id }), {
            ...inPlace,
            only: AFTER_SHOP_CHANGE,
            onSuccess: () => {
                // The row goes away with the button that had focus.
                heading.current?.focus();
                // Without this shop there can be other suggestions, and room for one more.
                router.reload({ only: ['shopSuggestions', 'packSizePrompt'] });
            },
        });
    };

    const pills = (className: string): ReactNode => (
        <StatusPills
            shared={sharing.url !== null}
            active={product.active}
            onOpenSharing={() => {
                setSharingOpen(true);
            }}
            onToggleTracking={() => {
                router.patch(route('app.products.tracking', { product: product.id }), { active: ! product.active }, { ...inPlace, only: ['product'] });
            }}
            className={className}
        />
    );

    return (
        <div>
            {/* The name shortens with an ellipsis rather than wrapping the trail and pushing Edit below. */}
            <div className="mb-4 flex items-center justify-between gap-1 sm:gap-3">
                <Breadcrumbs className="min-w-0 overflow-clip [overflow-clip-margin:4px]" items={[{ label: 'Products', href: route('app.products.index') }, { label: shortened(product.title) }]} />
                <div className="flex shrink-0 items-center gap-2">
                    <ListButton product={product} />
                    <ButtonLink size="sm" variant="primary" className="rounded-full!" icon={PencilSquareIcon} href={route('app.products.edit', { product: product.id })}>Edit</ButtonLink>
                </div>
            </div>

            <ProductSummary product={product} pills={pills} />
            <SharingDialog productId={product.id} sharing={sharing} open={sharingOpen} onClose={() => {
                setSharingOpen(false);
            }} />

            {/* Always in the DOM: a live region inserted with its text is not announced. */}
            <div role="status" aria-live="polite" data-test="shop-message">
                {message !== null && <Callout className="mt-6" icon={InformationCircleIcon}>{message}</Callout>}
            </div>

            <div className="mt-6 grid gap-6 min-[112.5rem]:grid-cols-[3fr_2fr] min-[112.5rem]:items-start">
                <section className="min-w-0 space-y-6">
                    <Card className="@container">
                        <ShopComparisonHeader product={product} shops={shops} suggestions={shopSuggestions ?? undefined} arrival={addShop} headingRef={heading} />
                        <ShopTable
                            shops={shops}
                            onEdit={(shop) => {
                                edit(shop, 'link');
                            }}
                            onAskSize={(shop) => {
                                edit(shop, 'size');
                            }}
                            onRemove={remove}
                        />
                        {shops.sizeInDoubt && <AiFeaturePrompt prompt={packSizePrompt} className="mt-4" />}
                        {editing !== null && edited !== undefined && (
                            <EditShopPanel key={`${editing.id}-${editing.times}`} productId={product.id} shop={edited} packUnits={shops.packUnits} focus={editing.focus} onMessage={setMessage} onClose={closePanel} />
                        )}
                    </Card>
                    <AlertsCard productId={product.id} alerts={alerts} />
                </section>
                <section className="min-w-0">
                    <PriceHistoryCard productId={product.id} history={history} />
                </section>
            </div>
        </div>
    );
}

/** One element whichever way it reads, so focus stays on it after a click. It names the next action rather than the state. */
function ListButton({ product: { id, onList } }: { product: PageProduct }): ReactElement {
    const [sending, setSending] = useState(false);

    const toggle = (): void => {
        const options = {
            ...inPlace,
            only: ['product', 'shoppingMenu'],
            onStart: (): void => {
                setSending(true);
            },
            onFinish: (): void => {
                setSending(false);
            },
        };

        if (onList) {
            router.delete(route('app.shopping-list.items.destroy', { product: id }), options);
        } else {
            router.post(route('app.shopping-list.items.store', { product: id }), {}, options);
        }
    };

    return (
        <Button size="sm" variant="ghost" className="rounded-full!" icon={onList ? CheckIcon : ListBulletIcon} loading={sending} onClick={toggle} data-test="shopping-list-toggle">
            {onList ? 'Remove from shopping list' : 'Add to shopping list'}
        </Button>
    );
}

/** A new product gets its category in a few seconds: ask until it is there, or known to be absent. */
function useCategoryPoll(categorising: boolean): void {
    const { start, stop } = usePoll(2000, { ...timedRequest, only: ['product'] }, { autoStart: false });

    useEffect(() => {
        if (categorising) {
            start();
        }

        return stop;
    }, [categorising, start, stop]);
}

/** Takes the suggested shop out of the address, so a reload does not check its page again. */
function useForgetSuggestion(hasSuggestion: boolean): void {
    useEffect(() => {
        if (! hasSuggestion) {
            return;
        }

        const address = new URL(window.location.href);
        address.searchParams.delete('suggest');
        address.searchParams.delete('finding');
        router.replace({ url: address.pathname + address.search, ...inPlace });
    }, [hasSuggestion]);
}

function shortened(title: string): string {
    return title.length > 40 ? `${title.slice(0, 40).trimEnd()}...` : title;
}
