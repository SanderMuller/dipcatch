import { ArrowPathIcon, QuestionMarkCircleIcon } from '@heroicons/react/16/solid';
import { ArrowDownIcon } from '@heroicons/react/24/outline';
import { Link } from '@inertiajs/react';
import type { ReactElement, ReactNode } from 'react';
import { CategorySuggestion } from '@/components/product/CategorySuggestion';
import { ProductThumb } from '@/components/product/ProductThumb';
import { PackLine, ShopPrice } from '@/components/shop/Price';
import { ShopDeal } from '@/components/shop/ShopDeal';
import { ShopLink } from '@/components/shop/ShopName';
import { Badge } from '@/components/ui/Badge';
import { Card } from '@/components/ui/Card';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Heading } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import type { Headline, PageProduct } from '@/types/product-page';

const small = 'text-base text-zinc-500 sm:text-sm dark:text-zinc-400';

/** The photo, the name and the price now. `pills` makes the two status buttons with a class of their own. */
export function ProductSummary({ product, pills }: { product: PageProduct; pills: (className: string) => ReactNode }): ReactElement {
    return (
        <Card className="@container sm:p-6!">
            <div className="flex flex-col gap-5 @2xl:flex-row @2xl:items-start @2xl:gap-14">
                {/* The pills render twice, and a container query shows one set: here beside the photo on a narrow card, in the title row on a wide one. */}
                <div className="flex items-start justify-between gap-4">
                    <ProductThumb src={product.image} size="size-32 @md:size-40 @2xl:size-52" />
                    {pills('flex-col items-end @2xl:hidden')}
                </div>
                <div className="min-w-0 flex-1">
                    <div className="flex items-start justify-between gap-4">
                        <FocusRegion className="min-w-0">
                            <Heading size="xl" level={1} className="text-2xl! font-semibold! tracking-tight sm:text-3xl!">{product.title}</Heading>
                            <div className={cn('mt-1 flex flex-wrap items-center gap-x-2 gap-y-1', small)} data-test="product-meta">
                                <span>{product.shopCount} {product.shopCount === 1 ? 'shop' : 'shops'}</span>
                                {/* Always present, so the result of a pending category is announced. */}
                                <span aria-live="polite" aria-atomic="true"><CategoryBadge product={product} /></span>
                            </div>
                            {product.suggestedCategory !== null && (
                                <CategorySuggestion className="mt-3" productId={product.id} label={product.suggestedCategory} data-test="product-category-suggestion" />
                            )}
                        </FocusRegion>
                        {pills('flex-wrap items-center justify-end @max-2xl:hidden')}
                    </div>
                    <dl className="mt-5 grid gap-4 rounded-2xl p-4 ring-1 ring-line @md:p-5 @xl:grid-cols-[1fr_auto] @xl:items-center">
                        <HeadlineBox headline={product.headline} />
                        <ChangeBox change={product.headline.change} />
                    </dl>
                </div>
            </div>
        </Card>
    );
}

function CategoryBadge({ product: { category, categorising } }: { product: PageProduct }): ReactElement {
    if (category !== null) {
        return (
            <Link href={route('app.products.index', {}, { category: category.value })} data-test="product-category-badge">
                <Badge size="sm">{category.label}</Badge>
            </Link>
        );
    }

    if (categorising) {
        return <span data-test="product-category-pending"><Badge size="sm" icon={ArrowPathIcon}>Finding a category…</Badge></span>;
    }

    return (
        <Link href={route('app.products.index', {}, { category: 'none' })} data-test="product-category-none">
            <Badge size="sm" icon={QuestionMarkCircleIcon}>No category</Badge>
        </Link>
    );
}

function HeadlineBox({ headline }: { headline: Headline }): ReactElement {
    const { perUnit, price, pack, unitLine, shop, deal, lowest } = headline;

    return (
        <div data-test="headline-price">
            <dt className={small}>{perUnit ? 'Best value' : 'Best price now'}</dt>
            <dd className="mt-1 text-3xl font-semibold tracking-tight tabular-nums @md:text-4xl">
                {perUnit && price !== null
                    ? (
                        <span className="inline-flex flex-wrap items-baseline gap-x-3">
                            <span>{price.text}</span>
                            {price.regular !== null && <del title="Regular price" className="text-lg font-normal text-zinc-500 decoration-1 dark:text-zinc-400">{price.regular}</del>}
                        </span>
                    )
                    : <ShopPrice price={price} />}
            </dd>
            {shop !== null && (
                <dd className={cn('mt-1 flex flex-wrap items-center gap-x-2', small)}>
                    {pack !== null && <PackLine line={pack} bundle={false} />}
                    {unitLine !== null && <span className="tabular-nums" data-test="headline-unit-line">{unitLine}</span>}
                    {(pack !== null || unitLine !== null) && <span aria-hidden="true">·</span>}
                    <ShopLink shop={shop} />
                </dd>
            )}
            {deal !== null && <dd><ShopDeal deal={deal} className="mt-3" /></dd>}
            {/* A note, not a warning: the headline already names the better buy, so the lowest pack price is context. */}
            {lowest !== null && (
                <dd className={cn('mt-3', small)} data-test="lowest-price-note">
                    Lowest price: {lowest.line} at{' '}
                    <ShopLink shop={lowest.shop} tooltip={false} className="align-bottom" />.
                    {lowest.costsMore !== null && ` ${lowest.costsMore}`}
                </dd>
            )}
        </div>
    );
}

const changeBox = 'flex flex-row-reverse items-baseline justify-end gap-3 rounded-xl px-4 py-3 @xl:flex-col-reverse @xl:items-stretch @xl:gap-0 @xl:px-5 @xl:py-4';

function ChangeBox({ change }: { change: Headline['change'] }): ReactElement {
    if (change === null) {
        return (
            <div className={cn(changeBox, 'bg-ink/5 text-zinc-500 dark:text-zinc-400')} data-test="no-drop">
                <dt className="text-base sm:text-sm @xl:mt-1">No drop right now</dt>
                <dd className="text-2xl font-semibold tracking-tight @xl:text-3xl" aria-hidden="true">–</dd>
            </div>
        );
    }

    return (
        <div className={cn(changeBox, 'bg-savings/10 text-savings-strong')} data-test={change.kind === 'drop' ? 'active-drop' : 'below-regular'}>
            <dt className="text-base sm:text-sm @xl:mt-1">{change.label}</dt>
            <dd className="flex items-center gap-1 text-2xl font-semibold tracking-tight tabular-nums @xl:text-3xl">
                <ArrowDownIcon className="size-6 shrink-0" aria-hidden="true" />
                {change.percent}%
            </dd>
        </div>
    );
}
