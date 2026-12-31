import { CheckIcon, SparklesIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { Badge } from '@/components/ui/Badge';
import type { ShopComparison } from '@/types/add-shop';

/** What says that a page sells the same product as the shops already tracked. */
export function PreviewSignals({ comparison, className }: { comparison: ShopComparison; className?: string | undefined }): ReactElement | null {
    const { barcodeShop, samePack, matchPercent } = comparison;

    if (barcodeShop === null && ! samePack && matchPercent === null) {
        return null;
    }

    return (
        <div className={`flex flex-wrap gap-2 ${className ?? ''}`} data-test="preview-signals">
            {barcodeShop !== null && <Badge size="sm" color="green" icon={CheckIcon} data-test="signal-barcode">Same barcode as {barcodeShop}</Badge>}
            {samePack && <Badge size="sm" color="green" icon={CheckIcon} data-test="signal-pack">Same pack as your other shops</Badge>}
            {matchPercent !== null && <Badge size="sm" color="green" icon={SparklesIcon} data-test="signal-ai">AI check: {matchPercent}% match</Badge>}
        </div>
    );
}
