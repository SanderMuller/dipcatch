import { ArrowTopRightOnSquareIcon, PlusIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { TitleDiff } from '@/components/shop/TitleDiff';
import { Button, ButtonLink } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import type { SuggestedProduct, SuggestedShop } from '@/types/dashboard';
import { MatchLabel } from './MatchLabel';

/** The shop's product beside the tracked one. A dialog: a dashboard card is too narrow for two columns. */
export function CompareShopDialog({ row, product, open, onClose, onReview }: {
    row: SuggestedShop;
    product: SuggestedProduct;
    open: boolean;
    onClose: () => void;
    onReview: () => void;
}): ReactElement {
    const { shop } = row;

    return (
        <Modal open={open} onClose={onClose} title="Is this the same product?" className="md:max-w-2xl">
            <div className="-mt-2 grid gap-3 sm:grid-cols-2" data-test="suggested-shop-comparison">
                <div className="rounded-xl bg-white p-3 ring-1 ring-ink/10 dark:bg-white/5 dark:ring-white/10">
                    <p className="flex items-center gap-1.5 text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">
                        <img src={shop.favicon} alt="" loading="lazy" className="size-4 rounded-sm" />
                        {shop.name}
                    </p>
                    <p className="mt-2 text-sm font-medium"><TitleDiff words={row.words} /></p>
                    <p className="mt-1 text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{row.price}</p>
                    <MatchLabel match={row.match} className="mt-2 inline-block" />
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <ButtonLink size="sm" iconTrailing={ArrowTopRightOnSquareIcon} href={shop.href} target="_blank" rel={shop.rel}>Open the page</ButtonLink>
                        <Button size="sm" variant="primary" icon={PlusIcon} onClick={() => {
                            onClose();
                            onReview();
                        }}>Review and add</Button>
                    </div>
                </div>
                <div className="rounded-xl bg-zinc-50 p-3 ring-1 ring-ink/10 dark:bg-white/5 dark:ring-white/10">
                    <p className="text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">Your product</p>
                    <div className="mt-2 flex items-start gap-3">
                        <ProductThumb src={product.image} size="size-16" />
                        <div className="min-w-0">
                            <p className="text-sm font-medium"><TitleDiff words={row.productWords} /></p>
                            {product.trackedAt.map((shopAndPack) => <p key={shopAndPack} className="truncate text-sm text-zinc-500 dark:text-zinc-400">{shopAndPack}</p>)}
                        </div>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
