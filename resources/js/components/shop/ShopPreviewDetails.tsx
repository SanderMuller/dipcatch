import type { ReactElement, ReactNode } from 'react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Heading, Text } from '@/components/ui/Text';
import type { ShopPreview } from '@/types/add-shop';
import { PreviewPhotos } from './PreviewPhotos';
import { OpenPageLink, ShopName } from './ShopName';

/**
 * What a shop's page says: its photos, its name for the product and the
 * price, per unit first when the page states a pack size, because that is
 * the figure shops are compared on. Goes beside each other in a wide enough
 * `@container` around it.
 */
export function ShopPreviewDetails({ preview, title, onChooseAnother }: {
    preview: ShopPreview;
    /** In place of the page's title. */
    title?: ReactNode;
    /** Back to the variants of the page, when DipCatch picked one itself. */
    onChooseAnother?: (() => void) | undefined;
}): ReactElement {
    const perUnit = preview.unitPrice !== null;
    const regularLead = perUnit ? preview.regularUnitPrice : preview.regularPrice;

    return (
        <div className="flex flex-col gap-4 @sm:flex-row @sm:items-start">
            <PreviewPhotos images={preview.images} shop={preview.shop} page={preview.page} />
            <div className="min-w-0 flex-1">
                <div className="flex items-center gap-1.5 text-sm text-zinc-500 dark:text-zinc-400">
                    <ShopName shop={preview.shop} />
                </div>
                {title ?? (preview.title !== '' && <Heading data-test="preview-title">{preview.title}</Heading>)}
                {preview.page !== null && <OpenPageLink shop={preview.page} className="mt-1" data-test="preview-open-page" />}
                <div className="mt-1 text-lg font-semibold tabular-nums" data-test="preview-price">
                    {preview.unitPrice ?? preview.price}
                    <RegularPrice price={regularLead} />
                    {preview.stock === 'out' && <Badge color="amber" size="sm" className="ms-2">Out of stock</Badge>}
                    {preview.stock === 'unknown' && <Badge size="sm" className="ms-2">Stock unknown</Badge>}
                </div>
                {preview.variantNote !== null && <Text size="sm" className="mt-1">{preview.variantNote}</Text>}
                {preview.variantPicked && onChooseAnother !== undefined && <PickedVariant onChooseAnother={onChooseAnother} className="mt-1" />}
                {preview.bundleLabel !== null && <Text size="sm" className="mt-1">{preview.bundleLabel}</Text>}
                {preview.packLine !== null && (
                    <Text size="sm" className="mt-1 tabular-nums" data-test="preview-pack">
                        {preview.packLine}
                        <RegularPrice price={preview.regularPrice} />
                    </Text>
                )}
                {preview.source !== null && <Text size="sm" className="mt-1">{preview.source}</Text>}
            </div>
        </div>
    );
}

function RegularPrice({ price }: { price: string | null }): ReactElement | null {
    return price === null ? null : <del title="Regular price" className="ms-1 text-zinc-500 dark:text-zinc-400">{price}</del>;
}

export function PickedVariant({ onChooseAnother, className }: { onChooseAnother: () => void; className: string }): ReactElement {
    return (
        <div className={`${className} flex flex-wrap items-center gap-x-2 text-sm text-zinc-500 dark:text-zinc-400`} data-test="picked-variant">
            <span>This page sells several packs. DipCatch picked the one that matches this product’s size.</span>
            <Button variant="ghost" size="xs" onClick={onChooseAnother}>Choose another</Button>
        </div>
    );
}
