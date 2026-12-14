import { useEffect, useMemo, useState } from 'preact/hooks';
import type { PagePreview, ProductSummary } from '../api/types';
import type { LocalProduct } from '../detect/product';
import { config } from '../shared/config';
import { errorText, formatAmount, formatPrice, t } from '../shared/i18n';
import { Actions, Body, Button, Framed, Heading, ItemRow, ProductRow, TrackingPill } from './components';
import { useFocusRescue } from './focus';
import { TrackFlow, type FlowState, type Sender } from './flow';

interface TrackPanelProps {
    url: string;
    sender: Sender;
    openUrl: (url: string) => void;
    /** Whether the page shows a product, by its own data or by the shop's product address; null when nothing checked it. */
    pageHasProduct?: boolean | null;
    /** The product as the page states it, shown until DipCatch's first answer. */
    localPage?: LocalProduct | null;
    onSaved?: () => void;
    onSignedIn?: () => void;
}

/**
 * Failures that, on a page with no product data, mean the page holds no
 * product: a shop's home page that has no price, or that the shop does not
 * serve to readers while its product pages are fine (bol.com).
 */
const NO_PRODUCT_CODES = new Set(['page_unreadable', 'shop_refuses_reading']);

/**
 * Track the page at `url`: the same steps in the toolbar popup and in the
 * in-page panel.
 */
export function TrackPanel(props: TrackPanelProps) {
    const [state, setState] = useState<FlowState>({ kind: 'loading', shop: TrackFlow.hostOf(props.url) });
    const flow = useMemo(() => new TrackFlow(props.url, props.sender, setState), [props.url, props.sender]);

    useEffect(() => {
        void flow.start();
    }, [flow]);

    const container = useFocusRescue<HTMLDivElement>(state);
    const [answered, setAnswered] = useState(false);

    useEffect(() => {
        if (state.kind !== 'loading') {
            setAnswered(true);
        }

        if (state.kind === 'saved') {
            props.onSaved?.();
        }
    }, [state.kind]);

    return (
        <div ref={container} tabIndex={-1} class="space-y-3 outline-none" aria-live="polite">
            <StateView state={state} flow={flow} openUrl={props.openUrl} pageHasProduct={props.pageHasProduct ?? null} onSignedIn={props.onSignedIn} localPage={answered ? null : props.localPage ?? null} />
        </div>
    );
}

function StateView(props: { state: FlowState; flow: TrackFlow; openUrl: (url: string) => void; pageHasProduct: boolean | null; onSignedIn?: () => void; localPage: LocalProduct | null }) {
    const { state, flow, openUrl, localPage } = props;

    switch (state.kind) {
        case 'loading':
            if (localPage !== null && localPage.title !== null) {
                return (
                    <div class="space-y-3" role="status">
                        <Framed>
                            <ItemRow image={localPage.image} title={localPage.title} price={formatPrice(localPage.price, localPage.currency)} meta={state.shop} lang={localPage.lang} />
                        </Framed>
                        <p class="flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400">
                            <span aria-hidden="true" class="size-3.5 animate-spin rounded-full border-2 border-solid border-zinc-300 border-t-zinc-700 motion-reduce:animate-none dark:border-zinc-600 dark:border-t-zinc-200" />
                            {t('checkingWithDipCatch')}
                        </p>
                    </div>
                );
            }

            return (
                <div class="flex items-center gap-3" role="status">
                    <div class="size-14 shrink-0 animate-pulse rounded-xl bg-amber-100/70 dark:bg-zinc-800" />
                    <Body>{t('loading', [state.shop ?? ''])}</Body>
                </div>
            );
        case 'signedOut':
            return (
                <>
                    <Body>{state.failed ? t('signInFailed') : t('signedOutBody')}</Body>
                    <Actions>
                        <Button onClick={() => void flow.signIn().then(() => flow.state.kind !== 'signedOut' && props.onSignedIn?.())}>{state.failed ? t('tryAgain') : t('signIn')}</Button>
                    </Actions>
                </>
            );
        case 'preview':
            return <PreviewView preview={state.preview} flow={flow} openUrl={openUrl} />;
        case 'variant':
            return (
                <>
                    <Heading>{t('variantHeading')}</Heading>
                    <ul class="space-y-2">
                        {state.variants.map((variant) => (
                            <li key={variant.key}>
                                <button type="button" class="w-full rounded-xl bg-white/60 px-3 py-2 text-left text-sm font-medium ring-1 ring-line hover:bg-white dark:bg-zinc-900 dark:hover:bg-zinc-800" onClick={() => void flow.chooseVariant(variant.key, state.productId)}>
                                    {variant.title ?? variant.key}
                                    {variant.price !== null ? <span class="font-normal text-zinc-500 tabular-nums dark:text-zinc-400"> · {variant.price}</span> : null}
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            );
        case 'notes':
            return <NotesView state={state} flow={flow} />;
        case 'saved':
            return (
                <>
                    <div class="flex items-center gap-2">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" class="size-5 shrink-0 text-savings-strong"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.86-9.86a.75.75 0 0 0-1.22-.88l-3.24 4.5-1.6-1.6a.75.75 0 1 0-1.06 1.06l2.22 2.22a.75.75 0 0 0 1.14-.09l3.76-5.21Z" clip-rule="evenodd" /></svg>
                        <Heading>{t('savedHeading')}</Heading>
                    </div>
                    <Framed><ProductRow product={state.product} /></Framed>
                    <Body>{t('savedBody')}</Body>
                    <Actions>
                        <Button onClick={() => openUrl(state.product.next_steps_url)}>{t('findMoreShops')}</Button>
                        <Button variant="link" onClick={() => openUrl(state.product.url)}>{t('openProduct')}</Button>
                    </Actions>
                </>
            );
        case 'error':
            return props.pageHasProduct === false && state.productId === null && NO_PRODUCT_CODES.has(state.error.code)
                ? <Body>{t('noProductOnPage')}</Body>
                : <ErrorView state={state} flow={flow} openUrl={openUrl} />;
    }
}

function PreviewView(props: { preview: PagePreview; flow: TrackFlow; openUrl: (url: string) => void }) {
    const { preview, flow, openUrl } = props;
    const [title, setTitle] = useState(preview.page?.title ?? '');
    const [choice, setChoice] = useState<string | null>(null);
    const page = preview.page;
    const price = page === null ? null : formatPrice(page.price, page.currency);
    const draft = preview.draft;

    const pageRow = page === null ? null : (
        <Framed><ItemRow image={page.image_url} title={page.title} price={price} meta={page.shop} /></Framed>
    );

    if (preview.match.kind === 'tracked') {
        const first = preview.match.products[0];

        return (
            <>
                <div class="flex items-start justify-between gap-3">
                    <Heading>{t('trackedHeading')}</Heading>
                    <TrackingPill />
                </div>
                <Framed>
                    <div class="space-y-3">
                        {preview.match.products.map((product) => <ProductRow key={product.id} product={product} />)}
                    </div>
                </Framed>
                {first !== undefined ? (
                    <Actions>
                        <Button onClick={() => openUrl(first.url)}>{t('openInDipCatch')}</Button>
                    </Actions>
                ) : null}
            </>
        );
    }

    if (preview.match.kind === 'strong') {
        const product = preview.match.products[0] as ProductSummary;

        return (
            <>
                {pageRow}
                <Heading>{t('strongHeading')}</Heading>
                <ProductRow product={product} />
                <Actions>
                    <Button onClick={() => void flow.addTo(product.id)}>{t('addThisShop')}</Button>
                    {draft !== null ? <Button variant="link" onClick={() => void flow.trackAsNew(draft, null)}>{t('trackAsNew')}</Button> : null}
                </Actions>
            </>
        );
    }

    if (preview.match.kind === 'choose') {
        return (
            <>
                {pageRow}
                <Heading>{t('chooseHeading')}</Heading>
                <fieldset class="space-y-2">
                    <legend class="sr-only">{t('chooseHeading')}</legend>
                    {preview.match.products.map((product) => (
                        <label key={product.id} class="flex cursor-pointer items-center gap-3 rounded-xl bg-white/60 p-2.5 ring-1 ring-line has-[:checked]:bg-white has-[:checked]:ring-2 has-[:checked]:ring-zinc-800 dark:bg-zinc-900 dark:has-[:checked]:ring-white">
                            <input type="radio" class="accent-zinc-800 dark:accent-white" name="dipcatch-choice" value={product.id} checked={choice === product.id} onChange={() => setChoice(product.id)} />
                            <ProductRow product={product} />
                        </label>
                    ))}
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-white/60 p-2.5 ring-1 ring-line has-[:checked]:bg-white has-[:checked]:ring-2 has-[:checked]:ring-zinc-800 dark:bg-zinc-900 dark:has-[:checked]:ring-white">
                        <input type="radio" class="accent-zinc-800 dark:accent-white" name="dipcatch-choice" value="new" checked={choice === 'new'} onChange={() => setChoice('new')} />
                        <span class="text-sm font-medium">{t('newProduct')}</span>
                    </label>
                </fieldset>
                <Actions>
                    <Button
                        disabled={choice === null}
                        onClick={() => {
                            if (choice === 'new' && draft !== null) {
                                void flow.trackAsNew(draft, null);
                            } else if (choice !== null && choice !== 'new') {
                                void flow.addTo(choice);
                            }
                        }}
                    >
                        {t('continue')}
                    </Button>
                </Actions>
            </>
        );
    }

    return (
        <>
            <Heading>{t('noneHeading')}</Heading>
            {pageRow}
            <label class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                {t('titleLabel')}
                <input type="text" class="mt-1.5 block w-full rounded-lg bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs ring-1 ring-zinc-500 outline-none focus:ring-2 focus:ring-zinc-800 dark:bg-zinc-900 dark:text-zinc-50 dark:ring-zinc-400 dark:focus:ring-white" value={title} maxLength={255} onInput={(event) => setTitle(event.currentTarget.value)} />
            </label>
            <Actions>
                {draft !== null ? (
                    <Button onClick={() => void flow.trackAsNew(draft, title.trim() === '' || title === page?.title ? null : title.trim())}>{t('trackAsNew')}</Button>
                ) : null}
            </Actions>
        </>
    );
}

function NotesView(props: { state: Extract<FlowState, { kind: 'notes' }>; flow: TrackFlow }) {
    const { shop, priceChanged } = props.state;
    const notes = shop.notes;
    const lines: string[] = [];

    if (priceChanged) {
        lines.push(t('notePriceChanged', [formatPrice(shop.page.price, shop.page.currency) ?? '?']));
    }

    if (notes.pack_size !== null) {
        lines.push(t('notePackSize', [formatAmount(notes.pack_size.page), formatAmount(notes.pack_size.product)]));
    }

    if (notes.variant_picked) {
        lines.push(t('noteVariantPicked'));
    }

    if (notes.doubts_same_product) {
        lines.push(t('noteDoubts'));
    }

    if (notes.tracked_elsewhere.length > 0) {
        lines.push(t('noteTrackedElsewhere', [notes.tracked_elsewhere.join(', ')]));
    }

    return (
        <>
            <Heading>{t('notesHeading')}</Heading>
            <Framed><ProductRow product={shop.product} /></Framed>
            <Body>{[shop.page.title, formatPrice(shop.page.price, shop.page.currency)].filter((part) => part !== null && part !== '').join(' · ')}</Body>
            <ul class="list-disc space-y-1 rounded-xl bg-soft-yellow/50 py-3 pr-3 pl-8 text-sm text-zinc-800 ring-1 ring-amber-200 dark:bg-soft-yellow dark:text-zinc-100 dark:ring-amber-900/60">
                {lines.map((line) => <li key={line}>{line}</li>)}
            </ul>
            <Actions>
                <Button onClick={() => void props.flow.confirmShop(shop.product.id, shop.draft)}>{t('addAnyway')}</Button>
                <Button variant="secondary" onClick={() => void props.flow.preview()}>{t('cancel')}</Button>
            </Actions>
        </>
    );
}

function ErrorView(props: { state: Extract<FlowState, { kind: 'error' }>; flow: TrackFlow; openUrl: (url: string) => void }) {
    const { error, productId } = props.state;
    const { flow, openUrl } = props;
    const [waiting, setWaiting] = useState(error.retryAfter !== null && error.retryAfter > 0);

    useEffect(() => {
        if (!waiting || error.retryAfter === null) {
            return undefined;
        }

        const timer = setTimeout(() => setWaiting(false), error.retryAfter * 1000);

        return () => clearTimeout(timer);
    }, [waiting, error.retryAfter]);

    const leads = Array.isArray(error.details.leads) ? (error.details.leads as Array<{ shop?: string; host: string }>) : [];
    const retry = () => void (productId === null ? flow.retryPreview() : flow.addTo(productId));

    return (
        <>
            <Body>{errorText(error.code, error.message)}</Body>
            {leads.length > 0 ? (
                <>
                    <Body>{t('notAShopLeads')}</Body>
                    <ul class="list-disc pl-5 text-sm">
                        {leads.map((lead) => <li key={lead.host}>{lead.shop ?? lead.host} ({lead.host})</li>)}
                    </ul>
                </>
            ) : null}
            <Actions>
                {error.actions.includes('keep_as_link') && productId !== null ? (
                    <Button onClick={() => void flow.keepAsLink(productId)}>{t('keepAsLink')}</Button>
                ) : null}
                {error.actions.includes('keep_as_link') && productId === null && flow.account !== null ? (
                    <Button variant="secondary" onClick={() => openUrl((flow.account as { add_product_url: string }).add_product_url)}>{t('addByHand')}</Button>
                ) : null}
                {error.actions.includes('upgrade') && flow.account !== null ? (
                    <Button onClick={() => openUrl((flow.account as { pricing_url: string }).pricing_url)}>{t('planLimitAction')}</Button>
                ) : null}
                {error.actions.includes('open_in_dipcatch') || error.actions.includes('verify_email') ? (
                    <Button onClick={() => openUrl(productId === null ? `${config.apiUrl}/app` : `${config.apiUrl}/app/products/${productId}`)}>{t('openInDipCatch')}</Button>
                ) : null}
                {error.actions.includes('try_again') || error.actions.includes('preview_again') || error.code === 'offline' || error.code === 'server_error' ? (
                    <Button variant="secondary" disabled={waiting} onClick={retry}>{t('tryAgain')}</Button>
                ) : null}
            </Actions>
        </>
    );
}
