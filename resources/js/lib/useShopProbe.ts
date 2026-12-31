import { useCallback, useEffect, useRef, useState } from 'react';
import type { ManualSelectors, ProbeResult } from '@/types/add-shop';
import { showRequestError } from './failures';
import { isAborted, postJson, RequestFailed } from './http';
import { route } from './routes';

type SelectorErrors = Partial<Record<keyof ManualSelectors, string>>;

export type ShopProbe = {
    /** The address that was checked last. */
    url: string;
    checking: boolean;
    /** What was found. Stays while the manual selectors or a chosen variant are checked. */
    result: ProbeResult | null;
    /** What is wrong with the manual selectors, by field. */
    errors: SelectorErrors;
    /** `findingId`: the web suggestion the address comes from. */
    check: (url: string, findingId?: number | null) => void;
    submitSelectors: (selectors: ManualSelectors) => void;
    chooseVariant: (key: string) => void;
    /** Back from a preview to the variants of the page. */
    chooseAnother: () => void;
    /** The last check once more, as after a draft that expired. */
    again: () => void;
    /** Stops the check that runs, and forgets what was found. */
    reset: () => void;
};

type Check = {
    url: string;
    finding_id?: number;
    variant_key?: string;
    selectors?: Omit<ManualSelectors, 'currency'>;
    currency?: string;
};

type State = Pick<ShopProbe, 'url' | 'checking' | 'result' | 'errors'>;

type Options = {
    productId: string | null;
    /** The shop no longer has the page: the suggestion it came from is dropped. */
    onGone?: (() => void) | undefined;
};

const NOTHING: State = { url: '', checking: false, result: null, errors: {} };

/**
 * Reads a shop's page for a product, or for a product still to be made. The
 * answer of an earlier check never replaces a later one: starting a check
 * stops the one before it.
 */
export function useShopProbe({ productId, onGone }: Options): ShopProbe {
    const [state, setState] = useState<State>(NOTHING);
    const running = useRef<AbortController | null>(null);
    const last = useRef<Check | null>(null);
    const gone = useRef(onGone);

    useEffect(() => {
        gone.current = onGone;
    }, [onGone]);

    const stop = useCallback((): void => {
        running.current?.abort();
        running.current = null;
    }, []);

    useEffect(() => stop, [stop]);

    const run = useCallback((check: Check, keepsResult = false): void => {
        stop();
        const request = new AbortController();
        running.current = request;
        last.current = check;
        setState((before) => ({ url: check.url, checking: true, result: keepsResult ? before.result : null, errors: {} }));

        const answer = (change: Partial<State>): void => {
            if (running.current === request) {
                running.current = null;
                setState((before) => ({ ...before, ...change, checking: false }));
            }
        };

        postJson<ProbeResult>(route('app.shop-probe'), { ...check, ...(productId === null ? {} : { product_id: productId }) }, request.signal)
            .then((result) => {
                if (running.current !== request) {
                    return;
                }

                answer({ result });

                if (result.state === 'error' && result.error.gone) {
                    gone.current?.();
                }
            })
            .catch((error: unknown) => {
                if (running.current !== request || isAborted(error)) {
                    return;
                }

                const errors = selectorErrors(error);

                if (errors !== null) {
                    answer({ errors });
                } else if (keepsResult) {
                    // The form with what was filled in stays.
                    showRequestError(error);
                    answer({});
                } else {
                    answer({ result: failed(error) });
                }
            });
    }, [productId, stop]);

    const check = useCallback((url: string, findingId: number | null = null): void => {
        run({ url: url.trim(), ...(findingId === null ? {} : { finding_id: findingId }) });
    }, [run]);

    const submitSelectors = useCallback(({ currency, ...selectors }: ManualSelectors): void => {
        run({ ...samePage(last.current), selectors, currency }, true);
    }, [run]);

    const chooseVariant = useCallback((key: string): void => {
        run({ ...samePage(last.current), variant_key: key }, true);
    }, [run]);

    const chooseAnother = useCallback((): void => {
        setState((before) => (before.result?.state === 'preview' && before.result.variants.length > 0
            ? { ...before, result: { state: 'variant_chooser', variants: before.result.variants, chosen: before.result.preview.variantKey } }
            : before));
    }, []);

    const again = useCallback((): void => {
        if (last.current !== null) {
            run(last.current);
        }
    }, [run]);

    const reset = useCallback((): void => {
        stop();
        last.current = null;
        setState(NOTHING);
    }, [stop]);

    return { ...state, check, submitSelectors, chooseVariant, chooseAnother, again, reset };
}

/** The page and the suggestion it comes from, without what was asked of it before. */
function samePage(check: Check | null): Check {
    return { url: check?.url ?? '', ...(check?.finding_id === undefined ? {} : { finding_id: check.finding_id }) };
}

/** Null when the selectors are not what was refused. */
function selectorErrors(error: unknown): SelectorErrors | null {
    if (! (error instanceof RequestFailed) || error.status !== 422) {
        return null;
    }

    const errors: SelectorErrors = {};

    for (const field of ['price', 'title', 'image'] as const) {
        const message = error.firstError(`selectors.${field}`);

        if (message !== null) {
            errors[field] = message;
        }
    }

    return Object.keys(errors).length === 0 ? null : errors;
}

/** In place, so the form says what happened, and as the usual toast where the page itself is the problem. */
function failed(error: unknown): ProbeResult {
    const refused = error instanceof RequestFailed && error.status === 422 ? error.firstError() : null;

    if (refused === null) {
        showRequestError(error);
    }

    return {
        state: 'error',
        error: {
            code: 'request_failed',
            message: refused ?? 'DipCatch could not check this page. Try it again.',
            gone: false,
            offersRequest: false,
            leads: [],
            lookingUpLeads: false,
            linkToken: null,
        },
    };
}
