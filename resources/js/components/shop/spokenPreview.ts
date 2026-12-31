import type { ShopProbe } from '@/lib/useShopProbe';
import type { ShopPreview } from '@/types/add-shop';

/** What a check found, for a screen reader: the shop, its price, and what to look at before adding it. */
function spokenPreview({ shop, price, comparison }: ShopPreview): string {
    return [
        `Price found at ${shop.name}: ${price}.`,
        comparison?.doubtsSameProduct === true ? 'This may be a different product. Check the name and the variant before you add it.' : null,
        comparison?.otherPack ?? null,
        comparison?.alreadyTracked ?? null,
    ].filter((part) => part !== null).join(' ');
}

/**
 * Where a check stands, for a status region that is always in the page. Empty
 * for an error: that is an alert, and says so itself.
 */
export function spokenCheck({ checking, result }: ShopProbe, reading: string): string {
    if (checking) {
        // The question stays on the page while its answer is looked up.
        return result === null ? reading : 'Looking it up…';
    }

    switch (result?.state) {
        case 'preview':
            return spokenPreview(result.preview);
        case 'variant_chooser':
            return 'Multiple variants on this page. Pick the one to track.';
        case 'manual_selector':
            return 'We couldn’t find the price on that page. Paste the CSS selector for the price element.';
        default:
            return '';
    }
}
