import { ExclamationTriangleIcon, InformationCircleIcon, PlusIcon, ScaleIcon } from '@heroicons/react/20/solid';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { ProductThumb } from '@/components/product/ProductThumb';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Skeleton } from '@/components/ui/Card';
import { Modal, ModalTitle } from '@/components/ui/Modal';
import { Spinner } from '@/components/ui/Spinner';
import { Text } from '@/components/ui/Text';
import { showRequestError } from '@/lib/failures';
import { getJson, isAborted, RequestFailed } from '@/lib/http';
import { route } from '@/lib/routes';
import { useLast } from '@/lib/useLast';
import { useShopProbe } from '@/lib/useShopProbe';
import type { ShopProbe } from '@/lib/useShopProbe';
import type { ProbeResult, ReviewItem, ReviewProduct, ShopComparison, ShopPreview, TitleWord } from '@/types/add-shop';
import { PreviewPhotos } from './PreviewPhotos';
import { PreviewSignals } from './PreviewSignals';
import { ProbeErrorMessage, ProbeFeedback } from './ProbeFeedback';
import { OpenPageLink, ShopName } from './ShopName';
import { PickedVariant } from './ShopPreviewDetails';
import { spokenCheck } from './spokenPreview';
import { TitleDiff } from './TitleDiff';
import { useAddShop } from './useAddShop';

export type SuggestionToReview = { productId: string; host: string };

type Props = {
    /** The suggestion the person picked; null keeps the dialog closed. */
    chosen: SuggestionToReview | null;
    onClose: () => void;
    /** Once the dialog is closed: a shop was added or a suggestion went, so the list needs to load again. */
    onChanged: () => void;
};

/** `removed`: the shop no longer sells it, so DipCatch dropped the suggestion itself. */
type Outcome = 'added' | 'declined' | 'removed' | 'skipped';

type Counts = Record<Outcome, number>;

const NONE: Counts = { added: 0, declined: 0, removed: 0, skipped: 0 };

/**
 * The dashboard's suggested shops one by one, each beside the product it
 * would join. Starts at the suggestion that was picked and then walks the
 * rest: the same product's first, then the next product's.
 */
export function ReviewShopsDialog({ chosen, onClose, onChanged }: Props): ReactElement {
    const shown = useLast(chosen);
    const [counts, setCounts] = useState(NONE);
    const [opened, setOpened] = useState(chosen);

    if (chosen !== null && chosen !== opened) {
        setOpened(chosen);
        setCounts(NONE);
    }

    const isOpen = useRef(false);

    useEffect(() => {
        isOpen.current = chosen !== null;
    }, [chosen]);

    const close = (): void => {
        onClose();

        if (counts.added + counts.declined + counts.removed > 0) {
            onChanged();
        }
    };

    const count = (outcome: Outcome): void => {
        setCounts((before) => ({ ...before, [outcome]: before[outcome] + 1 }));

        // The answer came after the dialog was closed.
        if (! isOpen.current && outcome !== 'skipped') {
            onChanged();
        }
    };

    return (
        <Modal open={chosen !== null} onClose={close} className="max-w-4xl" data-test="review-suggested-shops">
            {shown !== null && <Review key={`${shown.productId} ${shown.host}`} chosen={shown} counts={counts} onReviewed={count} onClose={close} />}
        </Modal>
    );
}

function Review({ chosen, counts, onReviewed, onClose }: { chosen: SuggestionToReview; counts: Counts; onReviewed: (outcome: Outcome) => void; onClose: () => void }): ReactElement {
    const { items, total, next } = useReviewItems(chosen, onClose);
    const isDone = items?.length === 0;
    const ending = total === 0 ? `${NOT_THERE_TITLE}. ${NOT_THERE_TEXT}` : `${DONE_TITLE}. ${summaryOf(counts)}`;

    return (
        <>
            {/* Around all steps: the end replaces the last of them. */}
            <p role="status" className="sr-only" data-test="review-ending">{isDone ? ending : ''}</p>
            <ReviewBody items={items} total={total} counts={counts} next={next} onReviewed={onReviewed} onClose={onClose} />
        </>
    );
}

function ReviewBody({ items, total, counts, next, onReviewed, onClose }: Pick<ReviewItems, 'items' | 'total' | 'next'> & { counts: Counts; onReviewed: (outcome: Outcome) => void; onClose: () => void }): ReactElement {
    const [current] = items ?? [];

    if (items === null) {
        return (
            <div className="py-6 text-center" data-test="review-loading">
                <Spinner className="mx-auto size-5" />
                <ModalTitle className="mt-3">Opening the suggestion…</ModalTitle>
            </div>
        );
    }

    if (current !== undefined) {
        return (
            <Step
                key={`${current.productId} ${current.host}`}
                item={current}
                position={total - items.length + 1}
                total={total}
                onReviewed={(outcome) => {
                    onReviewed(outcome);
                    next(current);
                }}
                onRemoved={() => {
                    // Counted now: the dialog can close before "Continue".
                    onReviewed('removed');
                }}
                onPass={() => {
                    next(current);
                }}
            />
        );
    }

    if (total === 0) {
        return (
            <div className="py-6 text-center" data-test="review-gone">
                <ModalTitle>{NOT_THERE_TITLE}</ModalTitle>
                <Text className="mx-auto mt-2 max-w-[48ch] text-pretty">{NOT_THERE_TEXT}</Text>
            </div>
        );
    }

    return (
        <div className="py-6 text-center" data-test="review-done">
            <ModalTitle>{DONE_TITLE}</ModalTitle>
            <Text className="mx-auto mt-2 max-w-[48ch] text-pretty">{summaryOf(counts)}</Text>
            <Button variant="primary" className="mt-6" autoFocus onClick={onClose}>Done</Button>
        </div>
    );
}

const NOT_THERE_TITLE = 'This suggestion is no longer there';
const NOT_THERE_TEXT = 'The shop may have been added or hidden in the meantime. Reload the dashboard to see the current suggestions.';
const DONE_TITLE = 'All suggestions reviewed';

type ReviewItems = {
    /** Null while they load. */
    items: ReviewItem[] | null;
    total: number;
    next: (reviewed: ReviewItem) => void;
};

function useReviewItems({ productId, host }: SuggestionToReview, onFailed: () => void): ReviewItems {
    const [items, setItems] = useState<ReviewItem[] | null>(null);
    const [total, setTotal] = useState(0);
    const failed = useRef(onFailed);

    useEffect(() => {
        failed.current = onFailed;
    }, [onFailed]);

    useEffect(() => {
        const request = new AbortController();

        getJson<{ items: ReviewItem[] }>(route('app.shop-review', {}, { product: productId, host }), request.signal)
            .then((answer) => {
                setItems(answer.items);
                setTotal(answer.items.length);
            })
            .catch((error: unknown) => {
                if (! isAborted(error)) {
                    showRequestError(error);
                    failed.current();
                }
            });

        return (): void => {
            request.abort();
        };
    }, [productId, host]);

    // Two answers can end the same step: the second must not take the next one away.
    const next = useCallback((reviewed: ReviewItem): void => {
        setItems((before) => (before?.[0] === reviewed ? before.slice(1) : before));
    }, []);

    return { items, total, next };
}

function summaryOf({ added, declined, removed, skipped }: Counts): string {
    const parts = [added === 0 ? 'You added no shops.' : `You added ${added} ${added === 1 ? 'shop' : 'shops'}.`];

    if (declined > 0) {
        parts.push(declined === 1 ? '1 suggestion is hidden for its product.' : `${declined} suggestions are hidden for their products.`);
    }

    if (removed > 0) {
        parts.push(removed === 1 ? '1 suggestion was removed, because the shop no longer sells the product.' : `${removed} suggestions were removed, because the shops no longer sell the products.`);
    }

    if (skipped > 0) {
        parts.push(skipped === 1 ? '1 skipped suggestion stays on the dashboard.' : `${skipped} skipped suggestions stay on the dashboard.`);
    }

    return parts.join(' ');
}

type StepProps = {
    item: ReviewItem;
    position: number;
    total: number;
    onReviewed: (outcome: Exclude<Outcome, 'removed'>) => void;
    onRemoved: () => void;
    /** On to the next one, with nothing to count. */
    onPass: () => void;
};

function Step({ item, position, total, onReviewed, onRemoved, onPass }: StepProps): ReactElement {
    const { productId, url, findingId, shop } = item;
    const { product, retry } = useReviewProduct(productId, onPass);
    const [declining, setDeclining] = useState(false);
    const removed = useRef(false);
    const probe = useShopProbe({
        productId,
        onGone: () => {
            removed.current = true;
            onRemoved();
        },
    });
    const { check, result } = probe;
    const comparison = result?.state === 'preview' ? result.preview.comparison : null;
    const pageGone = isGone(result);
    const heading = useRef<HTMLDivElement>(null);
    const { sending, add, keepLink } = useAddShop({
        productId,
        probe,
        // The dashboard behind the dialog loads again once, when it closes.
        only: ['errors'],
        onAdded: () => {
            onReviewed('added');
        },
    });

    useEffect(() => {
        check(url, findingId);
    }, [check, url, findingId]);

    // The buttons of the step before are gone, and the focus with them.
    useEffect(() => {
        heading.current?.focus({ preventScroll: true });
    }, []);

    // So is a button of this step, once what it asked for is there.
    const isLoaded = product !== null;
    const hasFailed = retry !== null;

    useEffect(() => {
        if (document.activeElement === null || document.activeElement === document.body) {
            heading.current?.focus({ preventScroll: true });
        }
    }, [result, isLoaded, hasFailed]);

    // The page can turn out to be gone while this is on its way: that counted already.
    const declined = (): void => {
        if (removed.current) {
            onPass();
        } else {
            onReviewed('declined');
        }
    };

    const decline = (): void => {
        const hide = hideRequest(item);

        if (hide === null) {
            declined();

            return;
        }

        router.post(hide.url, hide.data, {
            only: ['errors'],
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setDeclining(true);
            },
            onFinish: () => {
                setDeclining(false);
            },
            onSuccess: declined,
            onHttpException: ({ status }) => {
                if (status !== 404) {
                    return true;
                }

                // It was gone already.
                declined();

                return false;
            },
        });
    };

    const busy = declining || sending !== null;

    return (
        <div>
            <div ref={heading} tabIndex={-1} className="pe-8 focus:outline-hidden">
                <p className="text-sm font-medium text-zinc-500 tabular-nums dark:text-zinc-400" data-test="review-position">Suggestion {position} of {total}</p>
                <ModalTitle className="mt-1 text-balance">Is {shop.name} selling the same product?</ModalTitle>
                <div className="mt-3 h-1 overflow-hidden rounded-full bg-zinc-950/5 dark:bg-white/10" aria-hidden="true">
                    <div className="h-full rounded-full bg-brand" style={{ width: `${Math.round((position - 1) / Math.max(1, total) * 100)}%` }} />
                </div>
            </div>

            {/* Always in the step: one that comes with its text is not announced. */}
            <p role="status" className="sr-only" data-test="review-status">{pageGone ? `${GONE_TITLE}. ${GONE_TEXT}` : spokenCheck(probe, readingText(shop.name))}</p>

            <div className="mt-6 space-y-5" data-test="review-shop">
                <div className="grid gap-4 md:grid-cols-2">
                    <TrackedProduct product={product} title={comparison?.productTitle ?? null} onRetry={retry} />
                    <ShopPage item={item} probe={probe} currency={product?.currency} />
                </div>

                {comparison !== null && <Doubts comparison={comparison} />}

                <div
                    className="sticky bottom-0 -mx-6 -mb-6 grid grid-cols-2 gap-2 rounded-b-xl border-t border-zinc-950/5 bg-white px-6 pt-4 pb-6 sm:flex sm:items-center sm:gap-3 dark:border-white/10 dark:bg-zinc-800"
                    data-test="review-actions"
                >
                    {pageGone
                        ? <Button variant="primary" loading={declining} onClick={onPass} className="col-span-2 sm:ms-auto" data-test="review-next">Continue</Button>
                        : (
                            <>
                                <Button
                                    variant="ghost"
                                    aria-disabled={busy || undefined}
                                    onClick={() => {
                                        if (! busy) {
                                            onReviewed('skipped');
                                        }
                                    }}
                                    className="order-1 sm:order-none sm:me-auto"
                                    data-test="review-skip"
                                >
                                    Skip for now
                                </Button>
                                <Button
                                    loading={declining}
                                    onClick={() => {
                                        if (! busy) {
                                            decline();
                                        }
                                    }}
                                    className="order-1 sm:order-none"
                                    data-test="review-decline"
                                >
                                    Different product
                                </Button>
                                {result?.state === 'error' && result.error.linkToken !== null
                                    ? (
                                        <Button variant="primary" loading={sending === 'link'} onClick={declining ? undefined : keepLink} className="col-span-2" data-test="review-keep-link">Keep as a link</Button>
                                    )
                                    : (
                                        <Button variant="primary" icon={PlusIcon} loading={sending === 'shop'} aria-disabled={result?.state !== 'preview' || sending !== null || undefined} onClick={declining ? undefined : add} className="col-span-2" data-test="review-add">Add {shop.name}</Button>
                                    )}
                            </>
                        )}
                </div>
            </div>
        </div>
    );
}

function isGone(result: ProbeResult | null): boolean {
    return result?.state === 'error' && result.error.gone;
}

const GONE_TITLE = 'This shop no longer sells this product';
const GONE_TEXT = 'Its page is gone, so we removed this suggestion.';

function readingText(shop: string): string {
    return `Reading the product page on ${shop}. This takes a few seconds.`;
}

/** The product as it is now, with the shops added in the steps before. Null while it loads; `retry` is there once that failed. */
function useReviewProduct(id: string, onGone: () => void): { product: ReviewProduct | null; retry: (() => void) | null } {
    const [product, setProduct] = useState<ReviewProduct | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(1);
    const gone = useRef(onGone);

    useEffect(() => {
        gone.current = onGone;
    }, [onGone]);

    useEffect(() => {
        const request = new AbortController();

        getJson<ReviewProduct>(route('app.shop-review.product', { product: id }), request.signal)
            .then(setProduct)
            .catch((error: unknown) => {
                if (isAborted(error)) {
                    return;
                }

                if (error instanceof RequestFailed && error.status === 404) {
                    // Deleted or paused since the dialog opened.
                    gone.current();

                    return;
                }

                showRequestError(error);
                setFailed(true);
            });

        return (): void => {
            request.abort();
        };
    }, [id, attempt]);

    const retry = (): void => {
        setFailed(false);
        setAttempt((before) => before + 1);
    };

    return { product, retry: failed ? retry : null };
}

/** "Different product" hides the suggestion for this product. Null for one without a row to hide. */
function hideRequest({ productId, findingId, chain, externalId }: ReviewItem): { url: string; data: Record<string, string> } | null {
    if (findingId !== null) {
        return { url: route('app.products.findings.dismiss', { product: productId, finding: String(findingId) }), data: {} };
    }

    return chain === null || externalId === null
        ? null
        : { url: route('app.products.suggestions.dismiss', { product: productId }), data: { chain, external_id: externalId } };
}

const LIST_CLASS = 'mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-base sm:text-sm';
const TERM_CLASS = 'font-medium text-zinc-700 dark:text-zinc-300';
const VALUE_CLASS = 'text-zinc-500 dark:text-zinc-400';
const TITLE_CLASS = 'text-base font-medium text-zinc-900 sm:text-sm dark:text-white';

function TrackedProduct({ product, title, onRetry }: { product: ReviewProduct | null; title: TitleWord[] | null; onRetry: (() => void) | null }): ReactElement {
    const id = useId();

    return (
        <section className="min-w-0 rounded-xl bg-zinc-50 p-4 dark:bg-white/5" aria-labelledby={id} data-test="review-product">
            <p className="text-sm font-medium text-zinc-500 dark:text-zinc-400">Your product</p>
            {product === null && onRetry === null && (
                <div className="mt-3">
                    <PageSkeleton />
                    <h3 id={id} className="sr-only">Loading your product</h3>
                </div>
            )}
            {product === null && onRetry !== null && (
                <div className="mt-3 space-y-3" data-test="review-product-failed">
                    <h3 id={id} className={TITLE_CLASS}>Your product did not load</h3>
                    <Button size="sm" onClick={onRetry}>Try again</Button>
                </div>
            )}
            {product !== null && (
                    <>
                        <div className="mt-3 flex min-w-0 items-start gap-4">
                            <ProductThumb src={product.image} size="size-24" />
                            <div className="min-w-0 flex-1">
                                <h3 id={id} className={TITLE_CLASS} data-test="review-product-title">{title === null ? product.title : <TitleDiff words={title} />}</h3>
                                <dl className={LIST_CLASS}>
                                    <dt className={TERM_CLASS}>Size</dt>
                                    <dd className={VALUE_CLASS} data-test="review-product-size">{product.size ?? 'Not stated'}</dd>
                                    {product.cheapest !== null && (
                                        <>
                                            <dt className={TERM_CLASS}>Now</dt>
                                            <dd className={`truncate tabular-nums ${VALUE_CLASS}`}>{product.cheapest}</dd>
                                        </>
                                    )}
                                </dl>
                            </div>
                        </div>
                        <p className="mt-4 text-sm font-medium text-zinc-500 dark:text-zinc-400">Tracked at {product.shops.length} {product.shops.length === 1 ? 'shop' : 'shops'}</p>
                        <ul role="list" className="mt-2 space-y-1.5">
                            {product.shops.map((tracked) => (
                                <li key={tracked.id} className="flex min-w-0 items-center gap-2 text-base sm:text-sm">
                                    <ShopName shop={tracked.shop} className="text-zinc-700 dark:text-zinc-300" />
                                    {tracked.size !== null && <span className={`shrink-0 ${VALUE_CLASS}`}>{tracked.size}</span>}
                                    {tracked.price !== null && <span className={`ms-auto shrink-0 tabular-nums ${VALUE_CLASS}`}>{tracked.price}</span>}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
        </section>
    );
}

/** The shop being reviewed, as its page reads now. */
function ShopPage({ item: { shop }, probe, currency }: { item: ReviewItem; probe: ShopProbe; currency: string | undefined }): ReactElement {
    const id = useId();
    const { result } = probe;

    return (
        <section className="min-w-0 rounded-xl p-4 ring-1 ring-zinc-950/10 dark:ring-white/10" aria-labelledby={id} data-test="review-page">
            <p id={id} className="flex min-w-0 items-center gap-1.5 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                <span className="shrink-0">Shop to add</span>
                <span aria-hidden="true">·</span>
                <ShopName shop={shop} className="text-zinc-900 dark:text-white" />
            </p>

            {result === null && (
                <div className="mt-3 space-y-3" data-test="review-page-loading">
                    <p className="flex items-center gap-2 text-base text-zinc-600 sm:text-sm dark:text-zinc-300">
                        <Spinner />
                        {readingText(shop.name)}
                    </p>
                    <PageSkeleton />
                </div>
            )}

            {(result?.state === 'manual_selector' || result?.state === 'variant_chooser') && <div className="mt-3"><ProbeFeedback probe={probe} currency={currency} /></div>}

            {isGone(result) && <Callout icon={InformationCircleIcon} heading={GONE_TITLE} className="mt-3" data-test="review-page-gone">{GONE_TEXT}</Callout>}

            {result?.state === 'error' && ! result.error.gone && (
                <>
                    <Callout variant="danger" icon={ExclamationTriangleIcon} heading="DipCatch could not read this page" className="mt-3" role="alert" data-test="review-page-error">
                        <ProbeErrorMessage probe={probe} />
                    </Callout>
                    {result.error.linkToken !== null && <Text className="mt-2">You can keep it as a link. It is saved without a price, never decides the cheapest or the best value, and is checked again weekly.</Text>}
                </>
            )}

            {result?.state === 'preview' && <PageDetails preview={result.preview} onChooseAnother={probe.chooseAnother} />}
        </section>
    );
}

const STOCK = { in: 'In stock', out: 'Out of stock', unknown: 'Unknown' };

function PageDetails({ preview, onChooseAnother }: { preview: ShopPreview; onChooseAnother: () => void }): ReactElement {
    const { comparison } = preview;

    return (
        <>
            <div className="mt-3 flex min-w-0 items-start gap-4">
                <PreviewPhotos images={preview.images} shop={preview.shop} page={preview.page} className="size-24" />
                <div className="min-w-0 flex-1">
                    <h3 className={TITLE_CLASS} data-test="review-page-title">{comparison === null ? preview.title : <TitleDiff words={comparison.pageTitle} />}</h3>
                    <dl className={LIST_CLASS}>
                        <dt className={TERM_CLASS}>Size</dt>
                        <dd className={VALUE_CLASS} data-test="review-page-size">{preview.size ?? 'Not stated'}</dd>
                        <dt className={TERM_CLASS}>Price</dt>
                        <dd className={`tabular-nums ${VALUE_CLASS}`} data-test="review-page-price">{preview.price}{preview.unitPrice !== null && ` · ${preview.unitPrice}`}</dd>
                        <dt className={TERM_CLASS}>Stock</dt>
                        <dd className={VALUE_CLASS}>{STOCK[preview.stock]}</dd>
                    </dl>
                    {preview.variantNote !== null && <Text className="mt-2">{preview.variantNote}</Text>}
                    {preview.variantPicked && <PickedVariant onChooseAnother={onChooseAnother} className="mt-2" />}
                    {preview.page !== null && <OpenPageLink shop={preview.page} className="mt-2" data-test="review-open-page" />}
                </div>
            </div>
            {comparison !== null && <PreviewSignals comparison={comparison} className="mt-4" />}
        </>
    );
}

function Doubts({ comparison: { alreadyTracked, otherPack, doubtsSameProduct } }: { comparison: ShopComparison }): ReactElement | null {
    if (alreadyTracked === null && otherPack === null && ! doubtsSameProduct) {
        return null;
    }

    return (
        <div className="space-y-3">
            {doubtsSameProduct && (
                <Callout variant="warning" icon={ExclamationTriangleIcon} heading="This may be a different product" data-test="same-product-warning">
                    AI compared this page with the shops you already track. Check the name and the variant before you add it.
                </Callout>
            )}
            {otherPack !== null && <Callout icon={ScaleIcon} data-test="other-pack-note">{otherPack}</Callout>}
            {alreadyTracked !== null && <Callout variant="warning" icon={ExclamationTriangleIcon}>{alreadyTracked}</Callout>}
        </div>
    );
}

function PageSkeleton(): ReactElement {
    return (
        <div className="flex items-start gap-4" aria-hidden="true">
            <Skeleton className="size-24 shrink-0 rounded-xl" />
            <div className="flex-1 space-y-2">
                <Skeleton className="h-4 w-11/12" />
                <Skeleton className="h-4 w-2/3" />
                <Skeleton className="h-6 w-1/3" />
            </div>
        </div>
    );
}
