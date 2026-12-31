import { ExclamationTriangleIcon, ScaleIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { ProductThumb } from '@/components/product/ProductThumb';
import { ProHint } from '@/components/shell/Pro';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Skeleton } from '@/components/ui/Card';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Spinner } from '@/components/ui/Spinner';
import { Heading } from '@/components/ui/Text';
import { useShopProbe } from '@/lib/useShopProbe';
import type { ShopProbe } from '@/lib/useShopProbe';
import { besideOthers } from '@/lib/visits';
import type { ShopComparison, ShopPreview, ShopSuggestionsData } from '@/types/add-shop';
import { PreviewSignals } from './PreviewSignals';
import { ProbeErrorMessage, ProbeFeedback } from './ProbeFeedback';
import { ShopPreviewDetails } from './ShopPreviewDetails';
import { ShopSuggestions } from './ShopSuggestions';
import type { AcceptedSuggestion } from './ShopSuggestions';
import { spokenPreview } from './spokenPreview';
import { TitleDiff } from './TitleDiff';
import { useAddShop } from './useAddShop';

const CHECKING = 'Checking the price on the shop’s page. This can take a few seconds.';

type Props = {
    product: { id: string; title: string; currency: string };
    /** The page's deferred prop `shopSuggestions`; undefined while it loads. */
    suggestions: ShopSuggestionsData | null | undefined;
    /**
     * Checks this page at once: a suggestion picked elsewhere on the page, or
     * one from the address. Another object starts another check, so keep it in
     * state.
     */
    start?: AcceptedSuggestion | null | undefined;
    onAdded?: (() => void) | undefined;
};

/** Adds a shop to a product: paste a link or pick a suggestion, look at what the page says, confirm. */
export function AddShopPanel({ product, suggestions, start = null, onAdded }: Props): ReactElement {
    const [url, setUrl] = useState('');
    const [added, setAdded] = useState('');
    const probe = useShopProbe({
        productId: product.id,
        onGone: () => {
            router.reload({ ...besideOthers, only: ['shopSuggestions'] });
        },
    });
    const stage = stageOf(probe);
    const urlInput = useRef<HTMLInputElement>(null);
    const root = useFocusOnStage(stage, urlInput);
    const { check } = probe;

    const accept = ({ url: page, findingId = null }: AcceptedSuggestion): void => {
        setUrl(page);
        setAdded('');
        check(page, findingId);
    };

    const [started, setStarted] = useState<AcceptedSuggestion | null>(null);

    if (start !== null && start !== started) {
        setStarted(start);
        setUrl(start.url);
        setAdded('');
    }

    useEffect(() => {
        if (start !== null) {
            check(start.url, start.findingId ?? null);
        }
    }, [start, check]);

    const startAnew = (): void => {
        setUrl('');
        probe.reset();
    };

    const { sending, add, keepLink } = useAddShop({
        productId: product.id,
        probe,
        onAdded: () => {
            setAdded(probe.result?.state === 'preview' ? `${probe.result.preview.shop.name} was added.` : 'The page was kept as a link.');
            startAnew();
            onAdded?.();
        },
    });

    const spoken = (): string => {
        if (stage === 'checking') {
            return CHECKING;
        }

        return stage === 'preview' && probe.result?.state === 'preview' ? spokenPreview(probe.result.preview) : added;
    };

    // A shop that is being added cannot be stopped any more.
    const cancel = (): void => {
        if (sending === null) {
            startAnew();
        }
    };

    return (
        <div ref={root} tabIndex={-1} className="space-y-4 focus:outline-hidden">
            {/* Always in the page: one that comes with its text is not announced. */}
            <p role="status" className="sr-only" data-test="add-shop-status">{spoken()}</p>

            {/* Above the address: a suggestion is usually what someone with a link in mind wants as well. */}
            {stage === 'form' && <ShopSuggestions productId={product.id} suggestions={suggestions} expanded explainEmpty onAccept={accept} onAdded={onAdded} />}

            {stage === 'form' && (
                <form
                    className="space-y-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        accept({ url });
                    }}
                >
                    <Field id="add-shop-url" label="Add another shop" description="Paste a product link. We check the price and show you a preview before saving.">
                        <Input ref={urlInput} type="url" value={url} onValueChange={setUrl} placeholder="https://shop.example.com/product/123" required />
                    </Field>
                    <Button type="submit" variant="primary">Check price</Button>
                </form>
            )}

            {stage === 'checking' && <Checking onCancel={probe.reset} />}

            {stage === 'question' && <ProbeFeedback probe={probe} currency={product.currency} onCancel={cancel} />}

            {stage === 'preview' && probe.result?.state === 'preview' && (
                <Preview product={product} preview={probe.result.preview} onChooseAnother={probe.chooseAnother} adding={sending === 'shop'} onConfirm={add} onCancel={cancel} />
            )}

            {probe.result?.state === 'error' && ! probe.checking && (
                <Callout
                    variant="danger"
                    icon={ExclamationTriangleIcon}
                    heading="Could not add this shop"
                    role="alert"
                    actions={(
                        <>
                            <Button
                                onClick={() => {
                                    cancel();
                                    // This button goes away with the message, and it had focus.
                                    urlInput.current?.focus();
                                }}
                            >
                                Try a different URL
                            </Button>
                            {probe.result.error.linkToken !== null && <Button variant="primary" onClick={keepLink} aria-disabled={sending !== null || undefined}>{sending === 'link' ? 'Keeping…' : 'Keep as a link'}</Button>}
                        </>
                    )}
                >
                    <ProbeErrorMessage probe={probe} />
                    {probe.result.error.linkToken !== null && (
                        <p className="mt-2 text-zinc-500 dark:text-zinc-400">It is saved without a price, never decides the cheapest or the best value, and is checked again weekly — if the page becomes readable, DipCatch starts tracking it by itself.</p>
                    )}
                </Callout>
            )}
        </div>
    );
}

type Stage = 'form' | 'checking' | 'question' | 'preview';

function stageOf({ checking, result }: ShopProbe): Stage {
    if (result?.state === 'manual_selector' || result?.state === 'variant_chooser') {
        return 'question';
    }

    if (checking) {
        return 'checking';
    }

    return result?.state === 'preview' ? 'preview' : 'form';
}

/**
 * Each stage takes away the button that had focus. The next one gets it: the
 * address when the form is back, the panel itself otherwise.
 */
function useFocusOnStage(stage: Stage, urlInput: React.RefObject<HTMLInputElement | null>): React.RefObject<HTMLDivElement | null> {
    const root = useRef<HTMLDivElement>(null);
    const before = useRef(stage);

    useEffect(() => {
        if (before.current === stage) {
            return;
        }

        before.current = stage;

        if ([null, document.body, root.current].includes(document.activeElement as HTMLElement | null)) {
            (stage === 'form' ? urlInput.current : root.current)?.focus({ preventScroll: true });
        }
    }, [stage, urlInput]);

    return root;
}

function Checking({ onCancel }: { onCancel: () => void }): ReactElement {
    return (
        <div className="space-y-2" data-test="add-shop-checking">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p className="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                    <Spinner />
                    {CHECKING}
                </p>
                <Button size="xs" variant="ghost" onClick={onCancel}>Cancel</Button>
            </div>
            <Skeleton className="h-4 w-2/3" />
            <Skeleton className="h-20 w-full" />
        </div>
    );
}

function Preview({ product, preview, onChooseAnother, adding, onConfirm, onCancel }: {
    product: Props['product'];
    preview: ShopPreview;
    onChooseAnother: () => void;
    adding: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}): ReactElement {
    const { comparison } = preview;

    return (
        <div className="space-y-3">
            {comparison !== null && <Doubts comparison={comparison} productTitle={product.title} />}

            {/* A container query, not a breakpoint: the form sits in a narrow column on a wide screen. */}
            <div className="@container">
                <div className="grid gap-4 @xl:grid-cols-[minmax(0,1fr)_13rem]" data-test="preview-compare">
                    <ShopPreviewDetails
                        preview={preview}
                        title={comparison === null ? undefined : <Heading><TitleDiff words={comparison.pageTitle} data-test="preview-page-title" /></Heading>}
                        onChooseAnother={onChooseAnother}
                    />
                    {comparison !== null && <Tracked comparison={comparison} />}
                </div>
            </div>

            {comparison !== null && <PreviewSignals comparison={comparison} />}
            <AiFeaturePrompt prompt={comparison?.aiPrompt} />
            {comparison?.offersAiCheck === true && <ProHint upsell data-test="shop-check-pro-hint">Pro checks with AI whether this page sells the same product as your other shops, so a wrong flavour or variant does not slip in.</ProHint>}

            <div className="flex flex-wrap gap-2">
                <Button variant="primary" loading={adding} onClick={onConfirm} data-test="add-shop-confirm">Confirm: same product</Button>
                <Button onClick={onCancel} aria-disabled={adding || undefined}>Different product</Button>
            </div>
        </div>
    );
}

function Doubts({ comparison: { alreadyTracked, otherPack, doubtsSameProduct }, productTitle }: { comparison: ShopComparison; productTitle: string }): ReactElement {
    return (
        <>
            {alreadyTracked !== null && <Callout variant="warning" icon={ExclamationTriangleIcon}>{alreadyTracked}</Callout>}
            {otherPack !== null && <Callout icon={ScaleIcon} data-test="other-pack-note">{otherPack}</Callout>}
            {doubtsSameProduct && (
                <Callout variant="warning" icon={ExclamationTriangleIcon} heading="This may be a different product" data-test="same-product-warning">
                    AI compared this page with the shops you already track for {productTitle}. Check the name and the variant before you confirm.
                </Callout>
            )}
        </>
    );
}

/** The product as it is, beside the page that would join it. */
function Tracked({ comparison }: { comparison: ShopComparison }): ReactElement {
    return (
        <div className="rounded-xl bg-zinc-50 p-3 ring-1 ring-line dark:bg-white/5" data-test="preview-tracked">
            <p className="text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">Your product</p>
            <div className="mt-2 flex items-start gap-3 @xl:flex-col">
                <ProductThumb src={comparison.productImage} size="size-20 @xl:size-24" />
                <div className="min-w-0">
                    <p className="text-sm font-medium text-zinc-900 dark:text-white"><TitleDiff words={comparison.productTitle} data-test="preview-product-title" /></p>
                    <ul className="mt-1 space-y-0.5 text-sm text-zinc-500 dark:text-zinc-400">
                        {comparison.productShops.map((shop, index) => <li key={index} className="truncate">{shop}</li>)}
                    </ul>
                </div>
            </div>
        </div>
    );
}
