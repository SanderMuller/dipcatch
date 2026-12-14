import type { ComponentChildren } from 'preact';
import type { ProductSummary } from '../api/types';
import { formatPrice, t } from '../shared/i18n';
import { config } from '../shared/config';
import logo from './logo.png?inline';

export const CANVAS = 'relative isolate bg-amber-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-50';

export function Washes() {
    return (
        <>
            <div aria-hidden="true" class="pointer-events-none absolute -top-24 -left-20 -z-10 size-64 rounded-full bg-amber-200/40 blur-3xl dark:hidden" />
            <div aria-hidden="true" class="pointer-events-none absolute -right-20 -bottom-24 -z-10 size-64 rounded-full bg-rose-200/40 blur-3xl dark:hidden" />
        </>
    );
}

export function Card(props: { children: ComponentChildren }) {
    return <div class="rounded-2xl bg-white/80 p-4 ring-1 ring-zinc-200 ring-inset backdrop-blur-sm dark:bg-zinc-900/60 dark:ring-zinc-800">{props.children}</div>;
}

export function Brand(props: { openUrl: (url: string) => void }) {
    return (
        <a
            href={config.apiUrl}
            class="-m-1 flex items-center gap-2 rounded-lg p-1 text-base font-semibold tracking-tight hover:bg-zinc-800/5 focus-visible:outline-2 focus-visible:outline-zinc-800 dark:hover:bg-white/10 dark:focus-visible:outline-white"
            onClick={(event) => {
                event.preventDefault();
                props.openUrl(config.apiUrl);
            }}
        >
            <span class="flex size-7 items-center justify-center rounded-md bg-white p-0.5 ring-1 ring-line">
                <img src={logo} alt="" class="size-6" />
            </span>
            DipCatch
        </a>
    );
}

export function HeaderButton(props: { onClick: () => void; children: ComponentChildren }) {
    return (
        <button
            type="button"
            class="rounded-full px-3 py-1.5 text-sm font-medium text-zinc-700 hover:bg-white/70 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white"
            onClick={props.onClick}
        >
            {props.children}
        </button>
    );
}

export function Button(props: { onClick: () => void; children: ComponentChildren; variant?: 'primary' | 'secondary' | 'link'; disabled?: boolean }) {
    const style = {
        primary: 'rounded-full bg-zinc-800 px-4 py-2 text-sm font-medium text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.2)] hover:bg-zinc-900 disabled:opacity-50 dark:bg-white dark:text-zinc-800 dark:hover:bg-zinc-100',
        secondary: 'rounded-full bg-white px-4 py-2 text-sm font-medium text-zinc-800 shadow-xs ring-1 ring-zinc-300 hover:bg-zinc-50 disabled:opacity-50 dark:bg-zinc-800 dark:text-white dark:ring-zinc-600 dark:hover:bg-zinc-700',
        link: 'text-sm font-medium text-zinc-700 underline decoration-zinc-400 underline-offset-4 hover:text-zinc-900 hover:decoration-zinc-700 dark:text-zinc-300 dark:decoration-zinc-500 dark:hover:text-white',
    }[props.variant ?? 'primary'];

    return (
        <button type="button" class={style} onClick={props.onClick} disabled={props.disabled}>
            {props.children}
        </button>
    );
}

export function Heading(props: { children: ComponentChildren }) {
    return <h2 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-50">{props.children}</h2>;
}

export function Body(props: { children: ComponentChildren }) {
    return <p class="text-sm text-zinc-600 dark:text-zinc-300">{props.children}</p>;
}

export function Actions(props: { children: ComponentChildren }) {
    return <div class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-1">{props.children}</div>;
}

function Thumb(props: { src: string | null }) {
    if (props.src === null) {
        return <div class="size-14 shrink-0 rounded-xl bg-zinc-100 ring-1 ring-line dark:bg-zinc-800" aria-hidden="true" />;
    }

    return <img src={props.src} alt="" class="size-14 shrink-0 rounded-xl bg-white object-contain p-1 ring-1 ring-line" referrerpolicy="no-referrer" />;
}

export function ItemRow(props: { image: string | null; title: string | null; price: string | null; meta: string | null; lang?: string | null }) {
    return (
        <div class="flex items-center gap-3">
            <Thumb src={props.image} />
            <div class="min-w-0">
                <p lang={props.lang ?? undefined} class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-50">{props.title}</p>
                <p class="mt-0.5 flex flex-wrap items-baseline gap-x-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {props.price !== null ? <span class="font-semibold text-zinc-900 tabular-nums dark:text-zinc-50">{props.price}</span> : null}
                    {props.meta !== null ? <span>{props.meta}</span> : null}
                </p>
            </div>
        </div>
    );
}

export function ProductRow(props: { product: ProductSummary }) {
    const price = formatPrice(props.product.cheapest_price, props.product.currency);
    const shops = props.product.shop_count === 1 ? t('shopCountOne') : t('shopCountOther', [String(props.product.shop_count)]);

    return <ItemRow image={props.product.image_url} title={props.product.title} price={price} meta={price === null ? `${t('noPriceYet')} · ${shops}` : shops} />;
}

export function Framed(props: { children: ComponentChildren }) {
    return <div class="rounded-2xl p-3 ring-1 ring-line">{props.children}</div>;
}

export function TrackingPill() {
    return (
        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-paper py-0.5 pr-2.5 pl-2 text-xs font-medium ring-1 ring-line">
            <span aria-hidden="true" class="size-2 rounded-full bg-savings" />
            {t('trackingPill')}
        </span>
    );
}
