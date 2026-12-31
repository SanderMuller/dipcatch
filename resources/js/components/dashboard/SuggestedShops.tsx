import { ArrowTopRightOnSquareIcon, ArrowsRightLeftIcon, EllipsisHorizontalIcon, EyeSlashIcon, PlusIcon } from '@heroicons/react/20/solid';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { ProductThumb } from '@/components/product/ProductThumb';
import { ProHint } from '@/components/shell/Pro';
import { HideShopDialog } from '@/components/shop/HideShopDialog';
import type { ShopToHide } from '@/components/shop/HideShopDialog';
import { ReviewShopsDialog } from '@/components/shop/ReviewShopsDialog';
import type { SuggestionToReview } from '@/components/shop/ReviewShopsDialog';
import { Button, ButtonLink, buttonClass } from '@/components/ui/Button';
import { Card, Skeleton } from '@/components/ui/Card';
import { Menu, MenuButton, MenuItem } from '@/components/ui/Menu';
import { Text } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import { route } from '@/lib/routes';
import { useLast } from '@/lib/useLast';
import type { SuggestedProduct, SuggestedShop, SuggestedShopsData } from '@/types/dashboard';
import { CompareShopDialog } from './CompareShopDialog';
import { MatchLabel } from './MatchLabel';
import { iconButton } from './iconButton';
import { SectionHeading } from './SectionHeading';

const TITLE = 'Add suggested shops to your products';

/** `suggested` is a deferred prop: missing until it is read, and again after a change to the page. */
export function SuggestedShops({ suggested }: { suggested: SuggestedShopsData | undefined }): ReactElement {
    const shown = useLast(suggested);

    return shown === null ? <SuggestedShopsPlaceholder /> : <SuggestedShopsList suggested={shown} />;
}

function SuggestedShopsPlaceholder(): ReactElement {
    return (
        <section className="min-w-0" data-test="suggested-shops" aria-busy="true">
            <SectionHeading title={TITLE} text="Looking for other shops that sell your products…" />
            <Card className="mt-4 space-y-4 p-4!" aria-hidden="true">
                {[1, 2, 3, 4].map((line) => (
                    <div key={line} className="space-y-2">
                        <Skeleton className="h-4 w-2/3" />
                        <Skeleton className="h-3 w-1/2" />
                    </div>
                ))}
            </Card>
        </section>
    );
}

function SuggestedShopsList({ suggested }: { suggested: SuggestedShopsData }): ReactElement {
    const [reviewing, setReviewing] = useState<SuggestionToReview | null>(null);
    const [hiding, setHiding] = useState<ShopToHide | null>(null);

    return (
        <section className="min-w-0" data-test="suggested-shops">
            <SectionHeading title={TITLE} text={suggested.aiChecked
                ? 'Other shops that sell your products, most likely match first. DipCatch checks the price again once you add one.'
                : 'Other shops that sell your products, from a daily supermarket list. DipCatch checks the price again once you add one.'} />

            {suggested.products.length === 0
                ? <NoSuggestions offersPro={suggested.offersPro} />
                : (
                    <div className="@container mt-4">
                        <ul role="list" className="grid gap-3 @xl:grid-cols-2">
                            {suggested.products.map((product) => <SuggestedProductCard key={product.id} product={product} onReview={setReviewing} onHide={setHiding} />)}
                        </ul>
                    </div>
                )}

            {/* Outside the list: adding or hiding the last suggestion must not take an open dialog away. */}
            <HideShopDialog shop={hiding} only={['suggestedShops']} onClose={() => {
                setHiding(null);
            }} />
            <ReviewShopsDialog chosen={reviewing} onClose={() => {
                setReviewing(null);
            }} onChanged={() => {
                // A shop that was added counts on the rest of the page as well.
                router.reload({ only: ['suggestedShops', 'overview'] });
            }} />

            <AiFeaturePrompt prompt={suggested.aiPrompt} className="mt-4" />
        </section>
    );
}

function NoSuggestions({ offersPro }: { offersPro: boolean }): ReactElement {
    return (
        <>
            <div className="mt-4 rounded-2xl border border-dashed border-line px-6 py-10 text-center">
                <Text as="p" className="dark:text-zinc-400!">No suggested shops right now.</Text>
            </div>
            {offersPro && (
                <ProHint upsell className="mt-3" data-test="suggestions-pro-hint">
                    Pro finds more shops for you. It searches the web by name and by barcode, reads comparison sites, and checks with AI that each shop sells the same product.
                </ProHint>
            )}
        </>
    );
}

type RowActions = {
    onReview: (suggestion: SuggestionToReview) => void;
    onHide: (shop: ShopToHide) => void;
};

function SuggestedProductCard({ product, ...actions }: RowActions & { product: SuggestedProduct }): ReactElement {
    return (
        <li className="rounded-2xl border border-ink/10 bg-paper p-3 dark:border-white/10" data-test="suggested-product">
            <div className="flex min-w-0 items-center gap-3">
                <ProductThumb src={product.image} size="size-14" />
                <div className="min-w-0 flex-1">
                    <Link prefetch href={route('app.products.show', { product: product.id })} className="line-clamp-2 font-medium underline-offset-4 hover:underline">{product.title}</Link>
                    {product.now !== null && <p className="truncate text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{product.now}</p>}
                </div>
            </div>

            <ul role="list" className="mt-3 divide-y divide-ink/5 border-t border-ink/5 dark:divide-white/5 dark:border-white/5">
                {product.shops.map((row) => <SuggestedShopRow key={row.shop.host} row={row} product={product} {...actions} />)}
            </ul>
        </li>
    );
}

function SuggestedShopRow({ row, product, onReview, onHide }: RowActions & { row: SuggestedShop; product: SuggestedProduct }): ReactElement {
    const [comparing, setComparing] = useState(false);
    const { shop } = row;
    const review = (): void => {
        onReview({ productId: product.id, host: shop.host });
    };

    return (
        <li className="pt-2.5 not-last:pb-2.5" data-test="suggested-shop">
            <div className="flex items-center gap-2">
                <img src={shop.favicon} alt="" loading="lazy" className="size-5 shrink-0 rounded" />
                <p className="min-w-0 flex-1 truncate text-sm font-medium" title={row.title}>{shop.name}</p>
                <Tooltip content="Compare side by side">
                    <Button size="sm" variant="ghost" icon={ArrowsRightLeftIcon} aria-label={`Compare ${shop.name} with ${product.title}`} data-test="suggested-shop-compare" className={iconButton} onClick={() => {
                        setComparing(true);
                    }} />
                </Tooltip>
                <Tooltip content="Open the shop page">
                    <ButtonLink size="sm" variant="ghost" icon={ArrowTopRightOnSquareIcon} href={shop.href} target="_blank" rel={shop.rel} aria-label={`Open ${shop.name} in a new tab to check the product`} data-test="suggested-shop-open" className={iconButton} />
                </Tooltip>
                <Tooltip content="Review and add this shop">
                    <Button size="sm" icon={PlusIcon} aria-label={`Review ${shop.name} for ${product.title}`} data-test="suggested-shop-add" className={iconButton} onClick={review} />
                </Tooltip>
                <Menu trigger={(
                    <MenuButton className={buttonClass({ size: 'sm', variant: 'ghost', className: iconButton }, true)} aria-label={`Options for ${shop.name}`} data-test="suggested-shop-more">
                        <EllipsisHorizontalIcon className="size-4" aria-hidden="true" />
                    </MenuButton>
                )}>
                    <MenuItem icon={EyeSlashIcon} data-test="suggested-shop-hide" onSelect={() => {
                        onHide({ host: shop.host, name: shop.name });
                    }}>Don’t suggest {shop.name}</MenuItem>
                </Menu>
            </div>

            {/* Under the shop name, so the four buttons keep the first row to themselves; pl-7 lines it up with the name. */}
            <div className="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 pl-7">
                <p className="min-w-0 truncate text-sm text-zinc-500 tabular-nums dark:text-zinc-400" title={row.priceSource} data-test="suggested-shop-price">
                    {row.price}<span className="sr-only">. {row.priceSource}</span>
                </p>
                <MatchLabel match={row.match} />
            </div>
            {row.lead !== '' && <p className="truncate pl-7 text-xs text-zinc-500 dark:text-zinc-400" data-test="suggested-shop-lead">{row.lead}</p>}

            <CompareShopDialog row={row} product={product} open={comparing} onReview={review} onClose={() => {
                setComparing(false);
            }} />
        </li>
    );
}
