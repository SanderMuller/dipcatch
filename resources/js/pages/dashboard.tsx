import { ArrowRightIcon, ScaleIcon, SparklesIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { ProductRow, ProductRows } from '@/components/dashboard/ProductRow';
import { SectionHeading } from '@/components/dashboard/SectionHeading';
import { ShoppingTrips } from '@/components/dashboard/ShoppingTrips';
import { SuggestedShops } from '@/components/dashboard/SuggestedShops';
import { TrackingIdeas } from '@/components/dashboard/TrackingIdeas';
import { UncategorisedProducts } from '@/components/dashboard/UncategorisedProducts';
import { WorthALook } from '@/components/dashboard/WorthALook';
import { ProductCard } from '@/components/product/ProductCard';
import { ProductThumb } from '@/components/product/ProductThumb';
import { TrackProductButton } from '@/components/product/TrackProductButton';
import { ButtonLink } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Heading, Text, TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { DashboardOverview, SuggestedShopsData, TrackingIdeasData, UncategorisedProductsData } from '@/types/dashboard';
import type { ProductCard as ProductCardData } from '@/types/generated';

type Props = {
    canAddProduct: boolean;
    overview: DashboardOverview;
    trackingIdeas: TrackingIdeasData;
    uncategorised: UncategorisedProductsData | null;
    suggestedShops?: SuggestedShopsData | undefined;
};

export default function Dashboard({ canAddProduct, overview, trackingIdeas, uncategorised, suggestedShops }: Props): ReactElement {
    const hasProducts = overview.recent.length > 0;

    return (
        <div>
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <Heading size="xl" level={1} className="text-2xl! font-semibold! tracking-tight sm:text-3xl!">Dashboard</Heading>
                    <Text as="p" className="mt-1 dark:text-zinc-400!">Where to shop this week, what dropped, and what needs you.</Text>
                </div>

                <Link href={route('app.products.index')} className="inline-flex items-center gap-1 rounded-full bg-paper py-1 pr-2 pl-3 text-sm font-medium ring-1 ring-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                    All products
                    <ArrowRightIcon className="size-4 shrink-0" aria-hidden="true" />
                </Link>
            </div>

            {/* The add action sits where the product list has it, in the same left column, and the ideas sit beside it. */}
            <div className="mt-6 grid gap-3 lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-center lg:gap-x-8">
                <div>
                    <TrackProductButton canAdd={canAddProduct} />
                </div>

                <div className="min-w-0">
                    <TrackingIdeas ideas={trackingIdeas} />
                </div>
            </div>

            {! hasProducts && (
                <Callout className="mt-6" icon={SparklesIcon} heading="Track your first product">
                    Paste a product link and DipCatch watches it at every shop that sells it.
                </Callout>
            )}

            <div className="mt-8 grid items-start gap-x-8 gap-y-10 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div className="min-w-0 space-y-10">
                    <ShoppingTrips trips={overview.trips} />
                    <AtAlert products={overview.atAlert} />
                    {/* A product at its alert price shows above, not here as well. */}
                    {(overview.drops.length > 0 || overview.atAlert.length === 0) && <BiggestDrops drops={overview.drops} />}
                    <RecentlyAdded products={overview.recent} />
                </div>

                <aside className="min-w-0">
                    <FocusRegion className="space-y-8">
                        {overview.addSecondShopTo !== null && <SecondShopNudge productId={overview.addSecondShopTo} />}
                        {hasProducts && <SuggestedShops suggested={suggestedShops} />}
                        {hasProducts && <UncategorisedProducts uncategorised={uncategorised} />}
                        <WorthALook rows={overview.worthALook} />
                    </FocusRegion>
                </aside>
            </div>
        </div>
    );
}

function AtAlert({ products }: { products: ProductCardData[] }): ReactElement | null {
    if (products.length === 0) {
        return null;
    }

    return (
        <section data-test="at-alert">
            <SectionHeading title="At your alert price" text="At or under the price you set an alert for." />
            <Cards>
                {products.map((product) => <li key={product.id} className="min-w-0"><ProductCard product={product} /></li>)}
            </Cards>
        </section>
    );
}

function BiggestDrops({ drops }: { drops: DashboardOverview['drops'] }): ReactElement {
    return (
        <section data-test="biggest-drops">
            <div className="flex items-end justify-between gap-3">
                <div>
                    <SectionHeading title="Biggest drops" text="Cheaper than their normal price, biggest drop first." />
                </div>
                {drops.length > 0 && <TextLink href={route('app.products.index', {}, { discounted: 'true' })} subtle className="shrink-0 text-sm">All drops</TextLink>}
            </div>

            {drops.length === 0
                ? <Text size="sm" as="p" className="mt-3 dark:text-zinc-400!">No active drops right now. You hear from DipCatch as soon as a price drops far enough.</Text>
                : (
                    <Cards>
                        {drops.map((product) => (
                            <li key={product.id} className="min-w-0">
                                <ProductCard product={product}>
                                    {product.droppedAgo !== null && <Text size="sm" as="p" className="dark:text-zinc-400!">Dropped {product.droppedAgo}</Text>}
                                </ProductCard>
                            </li>
                        ))}
                    </Cards>
                )}
        </section>
    );
}

/** Sized by the column, not the window: from lg up a fixed-width sidebar sits beside it. */
function Cards({ children }: { children: ReactElement[] }): ReactElement {
    return (
        <div className="@container mt-4">
            <ul role="list" className="grid grid-cols-1 gap-4 sm:grid-cols-2 @3xl:grid-cols-3">{children}</ul>
        </div>
    );
}

function RecentlyAdded({ products }: { products: DashboardOverview['recent'] }): ReactElement | null {
    if (products.length === 0) {
        return null;
    }

    return (
        <section data-test="recently-added">
            <SectionHeading title="Recently added" text="The last products you added." />
            <ProductRows>
                {products.map((product) => (
                    <ProductRow key={product.id} product={product} picture={<ProductThumb src={product.image} size="size-10" className={product.active ? undefined : 'opacity-40 grayscale'} />}>
                        <p className="truncate text-sm text-zinc-500 dark:text-zinc-400">
                            Added {product.addedAgo} · {product.shopCount} {product.shopCount === 1 ? 'shop' : 'shops'}{! product.active && ' · Paused'}
                        </p>
                    </ProductRow>
                ))}
            </ProductRows>
        </section>
    );
}

/** Lands on the product with the add-shop form already open, so the button does what its label says in one step. */
function SecondShopNudge({ productId }: { productId: string }): ReactElement {
    return (
        <Callout
            icon={ScaleIcon}
            heading="Add a second shop to compare"
            actions={<ButtonLink size="sm" variant="primary" href={route('app.products.show', { product: productId }, { 'add-shop': 1 })} data-test="add-second-shop">Add a shop</ButtonLink>}
        >
            One shop gives you a price history. A second one tells you which shop is cheaper, per kilo, litre or piece.
        </Callout>
    );
}
