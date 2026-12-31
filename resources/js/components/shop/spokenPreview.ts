import type { ShopPreview } from '@/types/add-shop';

/** What a check found, for a screen reader: the shop, its price, and what to look at before adding it. */
export function spokenPreview({ shop, price, comparison }: ShopPreview): string {
    return [
        `Price found at ${shop.name}: ${price}.`,
        comparison?.doubtsSameProduct === true ? 'This may be a different product. Check the name and the variant before you add it.' : null,
        comparison?.otherPack ?? null,
        comparison?.alreadyTracked ?? null,
    ].filter((part) => part !== null).join(' ');
}
