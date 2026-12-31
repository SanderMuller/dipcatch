import { GlobeAltIcon } from '@heroicons/react/20/solid';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { ShopName } from '@/components/shop/ShopName';
import { Button } from '@/components/ui/Button';
import { Heading, Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import type { NameResults, NameSearchRow, WebSearchAnswer } from '@/types/wizard';

type Props = {
    results: NameResults;
    /** The last answer of the web search for this text. */
    web: WebSearchAnswer | null;
    searchingWeb: boolean;
    /** Off, the input holds other text than was searched: the web search never runs for words the results do not describe. */
    isCurrent: boolean;
    /** A search runs or a picked page is being read, and a pick now would be lost. */
    disabled: boolean;
    onPick: (url: string) => void;
    onSearchWeb: () => void;
};

/** What was found for a typed name: the catalogue and bol.com first, the web below on request. */
export function NameSearchResults({ results, web, searchingWeb, isCurrent, disabled, onPick, onSearchWeb }: Props): ReactElement {
    const { offered } = results.web;
    const block = web === null ? results.web.block : web.block;
    const note = block ?? web?.note ?? null;

    return (
        <section className="space-y-3" aria-labelledby="name-results-heading" data-test="name-results">
            <Heading level={3} id="name-results-heading" tabIndex={-1} className="focus:outline-none">Results for “{results.text}”</Heading>

            {results.rows.length === 0
                ? (
                    <Text className="text-zinc-500! dark:text-zinc-400!" data-test="name-results-empty">
                        {offered ? 'Nothing found in the supermarkets or at bol.com. Search the web, or paste the product’s link.' : 'Nothing found in the supermarkets or at bol.com. Paste the product’s link instead.'}
                    </Text>
                )
                : <Rows rows={results.rows} disabled={disabled} onPick={onPick} />}

            {results.bolFailed && <Text size="sm" className="text-zinc-500! dark:text-zinc-400!" data-test="name-results-bol-failed">bol.com did not answer. Try again in a moment.</Text>}

            {web?.found === true && (
                <>
                    <Heading level={3} id="web-results-heading" tabIndex={-1} className="pt-2 focus:outline-none">From the web</Heading>
                    {web.rows.length === 0
                        ? <Text className="text-zinc-500! dark:text-zinc-400!" data-test="web-results-empty">The web search found no shops for this name.</Text>
                        : <Rows rows={web.rows} disabled={disabled} onPick={onPick} />}
                </>
            )}

            {web?.found !== true && offered && (
                <>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button icon={GlobeAltIcon} onClick={onSearchWeb} disabled={block !== null || ! isCurrent} aria-disabled={searchingWeb || undefined} data-test="search-the-web">
                            {searchingWeb ? 'Searching the web…' : 'Search the web'}
                        </Button>
                    </div>
                    {note !== null && <Text size="sm" className="text-zinc-600! dark:text-zinc-400!" data-test="web-search-note">{note}</Text>}
                    {! isCurrent && <Text size="sm" className="text-zinc-500! dark:text-zinc-400!">Look up the new text first, then search the web for it.</Text>}
                </>
            )}

            {/* A link gets the name, photo and price read from the page; the hand form gets none of that, so the link is the way forward. */}
            <Text size="sm" className="text-zinc-500! dark:text-zinc-400!" data-test="name-results-paste-link">
                Not listed? Open the product at the shop you buy it from, copy the link from the address bar, and paste it in the field above.
            </Text>
        </section>
    );
}

function Rows({ rows, disabled, onPick }: { rows: NameSearchRow[]; disabled: boolean; onPick: (url: string) => void }): ReactElement {
    return (
        <ul role="list" className="divide-y divide-zinc-200 rounded-xl ring-1 ring-zinc-200 dark:divide-white/10 dark:ring-white/10">
            {rows.map((row) => (
                <li key={row.url} className="group">
                    <button
                        type="button"
                        onClick={() => {
                            onPick(row.url);
                        }}
                        disabled={disabled}
                        className="flex w-full items-center gap-4 p-3 text-left group-first:rounded-t-xl group-last:rounded-b-xl hover:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand disabled:opacity-60 dark:hover:bg-white/5"
                        data-test="name-result"
                    >
                        <RowPhoto row={row} />
                        <span className="min-w-0 flex-1">
                            <span className="block font-medium text-zinc-900 dark:text-white">{row.title}</span>
                            <span className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-sm text-zinc-500 dark:text-zinc-400">
                                <ShopName shop={row.shop} />
                                {row.packSize !== null && <span>{row.packSize}</span>}
                                {row.price !== null && <span className="font-medium text-zinc-700 tabular-nums dark:text-zinc-300">{row.price}</span>}
                            </span>
                            {row.snippet !== null && <span className="mt-1 line-clamp-2 block text-sm text-zinc-500 dark:text-zinc-400">{row.snippet}</span>}
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

/**
 * Every row keeps the slot, so the titles line up. Without a photo it shows
 * the shop's icon; a supermarket row asks for its page's photo over it, and
 * keeps the icon when there is none.
 */
function RowPhoto({ row }: { row: NameSearchRow }): ReactElement {
    if (row.photo !== null) {
        return <img src={row.photo} alt="" loading="lazy" referrerPolicy="no-referrer" className="size-16 flex-none rounded-lg bg-white object-contain p-1 ring-1 ring-zinc-200 sm:size-20 dark:ring-white/10" data-test="name-result-photo" />;
    }

    return (
        <span className="relative flex size-16 flex-none items-center justify-center overflow-hidden rounded-lg bg-zinc-50 ring-1 ring-zinc-200 sm:size-20 dark:bg-white/5 dark:ring-white/10" aria-hidden="true">
            <img src={row.shop.favicon} alt="" loading="lazy" className="size-7 rounded opacity-80" />
            {row.fetchedPhoto !== null && <FetchedPhoto src={row.fetchedPhoto} />}
        </span>
    );
}

/** "No photo" comes as an empty pixel, so only a picture of some size shows. */
function FetchedPhoto({ src }: { src: string }): ReactElement | null {
    const [state, setState] = useState<'loading' | 'shown' | 'none'>('loading');

    const judge = (image: HTMLImageElement): void => {
        setState(image.naturalWidth > 1 ? 'shown' : 'none');
    };

    if (state === 'none') {
        return null;
    }

    return (
        <img
            // A cached picture can be done before React listens for its events.
            ref={(image) => {
                if (state === 'loading' && image?.complete === true && image.naturalWidth > 0) {
                    judge(image);
                }
            }}
            src={src}
            alt=""
            loading="lazy"
            referrerPolicy="no-referrer"
            onLoad={(event) => {
                judge(event.currentTarget);
            }}
            onError={() => {
                setState('none');
            }}
            className={cn('absolute inset-0 size-full bg-white object-contain p-1 transition-opacity', { 'opacity-0': state === 'loading' })}
            data-test="name-result-fetched-photo"
        />
    );
}
