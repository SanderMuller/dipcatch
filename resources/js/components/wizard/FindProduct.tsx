import { ExclamationTriangleIcon } from '@heroicons/react/20/solid';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { ProbeErrorMessage, ProbeFeedback } from '@/components/shop/ProbeFeedback';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { Skeleton } from '@/components/ui/Card';
import { Field } from '@/components/ui/Field';
import { Input } from '@/components/ui/Input';
import { Text } from '@/components/ui/Text';
import { showRequestError } from '@/lib/failures';
import { focusSoon } from '@/lib/focus';
import { RequestFailed, postJson } from '@/lib/http';
import { route } from '@/lib/routes';
import { useShopProbe } from '@/lib/useShopProbe';
import type { NameResults, NameSearchAnswer, WebSearchAnswer, WizardStart } from '@/types/wizard';
import { ConfirmPreview } from './ConfirmPreview';
import type { PreviewFields } from './ConfirmPreview';
import { NameSearchResults } from './NameSearchResults';
import { IdeaHint, OtherWays } from './StartHints';

type Props = {
    start: WizardStart;
    announce: (message: string) => void;
    onLimit: (message: string | null) => void;
    /** `searched` is the text in the field once a name was searched, else empty. */
    onByHand: (searched: string) => void;
};

/**
 * Step 1's one input, for a shop link or a product name. A link goes to the
 * shop check; a name searches the catalogue and bol.com, and the web on
 * request. A pick sends the result's link through the same check.
 */
export function FindProduct({ start, announce, onLimit, onByHand }: Props): ReactElement {
    const probe = useShopProbe({ productId: null });
    const [query, setQuery] = useState('');
    const [queryError, setQueryError] = useState<string | null>(null);
    const [searching, setSearching] = useState(false);
    const [results, setResults] = useState<NameResults | null>(null);
    const [web, setWeb] = useState<WebSearchAnswer | null>(null);
    const [searchingWeb, setSearchingWeb] = useState(false);
    /** The name and photo as edited. They go with one reading of a page. */
    const [edited, setEdited] = useState<{ draft: string; fields: PreviewFields } | null>(null);
    /** What was edited while its page is read once more, to keep on the new reading. */
    const kept = useRef<{ url: string; fields: PreviewFields } | null>(null);
    const [readAgain, setReadAgain] = useState<string | null>(null);
    const nameSearch = useRef<AbortController | null>(null);
    const webSearch = useRef<AbortController | null>(null);
    const { result, url: checkedUrl } = probe;
    const searchesNow = searching || probe.checking;

    // The input and the list go away with a result, so focus moves on.
    useEffect(() => {
        if (result === null) {
            return;
        }

        if (result.state === 'error') {
            announce('We could not open that page.');
            focusSoon('wizard-probe-error');

            return;
        }

        if (result.state === 'preview' && kept.current?.url === checkedUrl) {
            setEdited({ draft: result.draft, fields: kept.current.fields });
            setReadAgain(result.draft);
        }

        kept.current = null;
        // What a search said no longer holds once a page is open.
        announce('');
        focusSoon('wizard-step-heading');
    }, [result, checkedUrl, announce]);

    const lookUp = async (): Promise<void> => {
        const request = new AbortController();
        nameSearch.current = request;
        setQueryError(null);
        setSearching(true);

        try {
            const answer = await postJson<NameSearchAnswer>(route('app.name-search'), { query }, request.signal);

            // Its results belong to the name before this one.
            webSearch.current?.abort();
            setWeb(null);

            if (answer.link !== null) {
                setResults(null);
                probe.check(answer.link);

                return;
            }

            probe.reset();
            setResults(answer);
            announce(answer.announcement);
            focusSoon('name-results-heading');
        } catch (error) {
            const message = error instanceof RequestFailed ? error.firstError('query') : null;

            if (message === null) {
                showRequestError(error);
            }

            setQueryError(message);
        } finally {
            setSearching(false);
        }
    };

    const searchTheWeb = async (): Promise<void> => {
        if (results === null || searchingWeb) {
            return;
        }

        const request = new AbortController();
        webSearch.current = request;
        setSearchingWeb(true);

        try {
            const answer = await postJson<WebSearchAnswer>(route('app.name-search.web'), { ticket: web?.ticket ?? results.web.ticket }, request.signal);

            setWeb(answer);
            announce(answer.announcement);
            // The button can be gone, or off, with the answer.
            focusSoon(answer.found ? 'web-results-heading' : 'name-results-heading');
        } catch (error) {
            showRequestError(error);
        } finally {
            setSearchingWeb(false);
        }
    };

    const startOver = (): void => {
        kept.current = null;
        setEdited(null);
        onLimit(null);
        probe.reset();
        focusSoon('create-product-url');
    };

    const byHand = (): void => {
        // This stays behind the form by hand: an answer to it would move the focus.
        nameSearch.current?.abort();

        if (probe.checking) {
            probe.reset();
        }

        onByHand(results === null ? '' : query.trim());
    };

    if (result?.state === 'preview') {
        const fields = edited?.draft === result.draft ? edited.fields : { title: result.preview.title, imageUrl: result.preview.imageUrl ?? '' };

        return (
            <ConfirmPreview
                preview={result.preview}
                draft={result.draft}
                fields={fields}
                onChange={(next) => {
                    setEdited({ draft: result.draft, fields: next });
                }}
                wasReadAgain={readAgain === result.draft}
                onReadAgain={() => {
                    kept.current = { url: checkedUrl, fields };
                    probe.again();
                }}
                onLimit={onLimit}
                onStartOver={startOver}
            />
        );
    }

    if (result !== null && result.state !== 'error') {
        return <ProbeFeedback probe={probe} onCancel={startOver} />;
    }

    return (
        <>
            {start.idea !== null && <IdeaHint idea={start.idea} />}

            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (! searchesNow) {
                        void lookUp();
                    }
                }}
            >
                <Field
                    id="create-product-url"
                    label="Product link or name"
                    description="Paste a product link, or type the name to search the supermarkets and bol.com. We pick up the name, the photo and the price, and suggest when to alert you."
                    error={queryError}
                >
                    <Input value={query} onValueChange={setQuery} placeholder="https://… or Calvé pindakaas 650 g" autoComplete="off" required autoFocus />
                </Field>
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" variant="primary" aria-disabled={searchesNow || undefined}>{searchesNow ? 'Looking it up…' : 'Look up this product'}</Button>
                    <Button variant="ghost" onClick={byHand}>Add it by hand instead</Button>
                </div>
            </form>

            {searchesNow && (
                <div className="space-y-2" aria-hidden="true">
                    <Skeleton className="h-4 w-2/3" />
                    <Skeleton className="h-20 w-full" />
                </div>
            )}

            {result !== null && ! searchesNow && (
                <Callout variant="danger" icon={ExclamationTriangleIcon} heading="We could not open that page" id="wizard-probe-error" tabIndex={-1} className="focus:outline-none">
                    <ProbeErrorMessage probe={probe} />
                    <Text className="mt-2">
                        Can’t reach the page? You can <button type="button" onClick={byHand} className="font-medium text-accent-content underline decoration-accent-content/20 underline-offset-[6px] hover:decoration-current">fill the product in yourself</button>.
                    </Text>
                </Callout>
            )}

            {results === null
                ? <OtherWays assistant={start.assistant} extensionUrl={start.extensionUrl} />
                : (
                    <NameSearchResults
                        results={results}
                        web={web}
                        searchingWeb={searchingWeb}
                        isCurrent={query.trim() === results.text}
                        disabled={searchesNow}
                        onPick={probe.check}
                        onSearchWeb={() => {
                            void searchTheWeb();
                        }}
                    />
                )}
        </>
    );
}
