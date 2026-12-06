import type { ComponentChildren } from 'preact';
import type { ProductSummary } from '../api/types';
import { formatPrice, t } from '../shared/i18n';

export function Button(props: { onClick: () => void; children: ComponentChildren; variant?: 'primary' | 'secondary' | 'link'; disabled?: boolean }) {
    const style = {
        primary: 'rounded-full bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-50 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200',
        secondary: 'rounded-full px-4 py-2 text-sm font-medium text-zinc-700 ring-1 ring-zinc-300 hover:bg-zinc-100 disabled:opacity-50 dark:text-zinc-200 dark:ring-zinc-700 dark:hover:bg-zinc-800',
        link: 'text-sm text-brand dark:text-[#8b9bff] underline underline-offset-2 hover:no-underline',
    }[props.variant ?? 'primary'];

    return (
        <button type="button" class={style} onClick={props.onClick} disabled={props.disabled}>
            {props.children}
        </button>
    );
}

export function Heading(props: { children: ComponentChildren }) {
    return <h2 class="text-base font-semibold text-zinc-900 dark:text-zinc-50">{props.children}</h2>;
}

export function Body(props: { children: ComponentChildren }) {
    return <p class="text-sm text-zinc-600 dark:text-zinc-300">{props.children}</p>;
}

export function Actions(props: { children: ComponentChildren }) {
    return <div class="flex flex-wrap items-center gap-3 pt-1">{props.children}</div>;
}

export function Thumb(props: { src: string | null }) {
    if (props.src === null) {
        return <div class="size-12 shrink-0 rounded-lg bg-zinc-100 dark:bg-zinc-800" aria-hidden="true" />;
    }

    return <img src={props.src} alt="" class="size-12 shrink-0 rounded-lg bg-white object-contain ring-1 ring-zinc-200" referrerpolicy="no-referrer" />;
}

export function ProductRow(props: { product: ProductSummary }) {
    const price = formatPrice(props.product.cheapest_price, props.product.currency);

    return (
        <div class="flex items-center gap-3">
            <Thumb src={props.product.image_url} />
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-50">{props.product.title}</p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{[price ?? t('noPriceYet'), t('trackedShops', [String(props.product.shop_count)])].join(' · ')}</p>
            </div>
        </div>
    );
}
