import { useEffect, useMemo, useState } from 'preact/hooks';
import type { PagePreview, ProductSummary } from '../api/types';
import { config } from '../shared/config';
import { errorText, formatAmount, formatPrice, t } from '../shared/i18n';
import { Actions, Body, Button, Heading, ProductRow, Thumb } from './components';
import { useFocusRescue } from './focus';
import { TrackFlow, type FlowState, type Sender } from './flow';

interface TrackPanelProps {
    url: string;
    sender: Sender;
    openUrl: (url: string) => void;
}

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

    return (
        <div ref={container} tabIndex={-1} class="space-y-3 outline-none" aria-live="polite">
            <StateView state={state} flow={flow} openUrl={props.openUrl} />
        </div>
    );
}

function StateView(props: { state: FlowState; flow: TrackFlow; openUrl: (url: string) => void }) {
    const { state, flow, openUrl } = props;

    switch (state.kind) {
        case 'loading':
            return (
                <div class="flex items-center gap-3" role="status">
                    <div class="size-12 animate-pulse rounded-lg bg-zinc-100 dark:bg-zinc-800" />
                    <Body>{t('loading', [state.shop ?? ''])}</Body>
                </div>
            );
        case 'signedOut':
            return (
                <>
                    <Body>{state.failed ? t('signInFailed') : t('signedOutBody')}</Body>
                    <Actions>
                        <Button onClick={() => void flow.signIn()}>{state.failed ? t('tryAgain') : t('signIn')}</Button>
                    </Actions>
                </>
            );
        case 'preview':
            return <PreviewView preview={state.preview} flow={flow} openUrl={openUrl} />;
        case 'variant':
            return (
                <>
                    <Heading>{t('variantHeading')}</Heading>
                    <ul class="space-y-1">
                        {state.variants.map((variant) => (
                            <li key={variant.key}>
                                <button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm ring-1 ring-zinc-200 hover:bg-zinc-50 dark:ring-zinc-700 dark:hover:bg-zinc-800" onClick={() => void flow.chooseVariant(variant.key, state.productId)}>
                                    {variant.title ?? variant.key}
                                    {variant.price !== null ? <span class="text-zinc-500 dark:text-zinc-400"> · {variant.price}</span> : null}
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
                    <Heading>{t('savedHeading')}</Heading>
                    <ProductRow product={state.product} />
                    <Body>{t('savedBody')}</Body>
                    <Actions>
                        <Button onClick={() => openUrl(state.product.next_steps_url)}>{t('findMoreShops')}</Button>
                        <Button variant="link" onClick={() => openUrl(state.product.url)}>{t('openProduct')}</Button>
                    </Actions>
                </>
            );
        case 'error':
            return <ErrorView state={state} flow={flow} openUrl={openUrl} />;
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
        <div class="flex items-center gap-3">
            <Thumb src={page.image_url} />
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-50">{page.title}</p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{[price, page.shop].filter(Boolean).join(' · ')}</p>
            </div>
        </div>
    );

    if (preview.match.kind === 'tracked') {
        const first = preview.match.products[0];

        return (
            <>
                <Heading>{t('trackedHeading')}</Heading>
                {preview.match.products.map((product) => <ProductRow key={product.id} product={product} />)}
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
                        <label key={product.id} class="flex cursor-pointer items-center gap-2 rounded-lg p-2 ring-1 ring-zinc-200 has-[:checked]:ring-2 has-[:checked]:ring-brand dark:ring-zinc-700">
                            <input type="radio" name="dipcatch-choice" value={product.id} checked={choice === product.id} onChange={() => setChoice(product.id)} />
                            <ProductRow product={product} />
                        </label>
                    ))}
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg p-2 ring-1 ring-zinc-200 has-[:checked]:ring-2 has-[:checked]:ring-brand dark:ring-zinc-700">
                        <input type="radio" name="dipcatch-choice" value="new" checked={choice === 'new'} onChange={() => setChoice('new')} />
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
            <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-300">
                {t('titleLabel')}
                <input type="text" class="mt-1 block w-full rounded-lg px-3 py-2 text-sm ring-1 ring-zinc-500 dark:bg-zinc-900 dark:ring-zinc-400" value={title} maxLength={255} onInput={(event) => setTitle(event.currentTarget.value)} />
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
            <ProductRow product={shop.product} />
            <Body>{[shop.page.title, formatPrice(shop.page.price, shop.page.currency)].filter((part) => part !== null && part !== '').join(' · ')}</Body>
            <ul class="list-disc space-y-1 pl-5 text-sm text-zinc-700 dark:text-zinc-200">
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
    const retry = () => void (productId === null ? flow.preview() : flow.addTo(productId));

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
