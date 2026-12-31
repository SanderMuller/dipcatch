import { ClockIcon, ExclamationTriangleIcon, ScaleIcon } from '@heroicons/react/16/solid';
import { Link } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import type { IconType } from '@/components/ui/Button';
import { cn } from '@/lib/cn';
import { route } from '@/lib/routes';
import type { WorthALook as WorthALookRow } from '@/types/dashboard';
import { ProductRow, ProductRows } from './ProductRow';
import { SectionHeading } from './SectionHeading';

const KINDS: Record<WorthALookRow['kind'], { icon: IconType; tone: string }> = {
    ending: { icon: ClockIcon, tone: 'text-chart-line' },
    failing: { icon: ExclamationTriangleIcon, tone: 'text-alert' },
    single: { icon: ScaleIcon, tone: 'text-zinc-500 dark:text-zinc-400' },
};

export function WorthALook({ rows }: { rows: WorthALookRow[] }): ReactElement | null {
    if (rows.length === 0) {
        return null;
    }

    return (
        <section className="min-w-0" data-test="worth-a-look">
            <SectionHeading title="Worth a look" text="Deals about to stop, and products DipCatch cannot follow well." />
            <ProductRows>
                {rows.map((row) => (
                    <ProductRow key={row.key} product={row.product} picture={<Picture row={row} />}>
                        <p className="text-sm text-zinc-500 dark:text-zinc-400">
                            {row.note}
                            {row.kind === 'single' && <> <Link href={route('app.products.show', { product: row.product.id }, { 'add-shop': 1 })} className="relative z-10 font-medium text-brand underline underline-offset-4">Add a shop</Link></>}
                        </p>
                    </ProductRow>
                ))}
            </ProductRows>
        </section>
    );
}

function Picture({ row }: { row: WorthALookRow }): ReactElement {
    const { icon: Icon, tone } = KINDS[row.kind];

    return (
        <div className="relative shrink-0">
            <ProductThumb src={row.product.image} size="size-10" />
            <span className="absolute -right-1.5 -bottom-1.5 flex size-5 items-center justify-center rounded-full bg-paper shadow-xs ring-1 ring-line dark:bg-zinc-900 dark:ring-white/10" aria-hidden="true">
                <Icon className={cn('size-3.5', tone)} />
            </span>
        </div>
    );
}
