import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { Spinner } from '@/components/ui/Spinner';
import { Text } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { timedRequest } from '@/lib/failures';
import type { ShopSuggestionsData } from '@/types/add-shop';

const STEPS = ['Checking the DipCatch catalogue', 'Reading product feeds', 'Searching the web', 'Reading shop pages', 'Comparing products and pack sizes', 'Evaluating the results'];

/**
 * While web discovery runs: loads the list again every few seconds, for a
 * bounded time from when this appears. Give it another `key` to start that
 * time over. The bar and its steps are an estimate, because the search has no
 * fixed length; only the count of shops is real. Once the list no longer
 * loads by itself a plain line stays: a bar that stopped claims more than
 * anyone knows. All of it is hidden from screen readers, which hear the
 * status line of the list.
 */
export function DiscoveryProgress({ data, belowList }: { data: ShopSuggestionsData; belowList: boolean }): ReactElement {
    const place = useRef<HTMLDivElement>(null);
    const polls = usePolling(place, data.polling);
    const progress = useProgress(data);
    const step = Math.min(STEPS.length - 1, Math.floor(progress / 95 * STEPS.length));

    if (! polls) {
        return (
            <Text className={cn('flex items-center gap-1.5', { 'mt-2': belowList })} aria-hidden="true" data-test="web-discovery-running">
                <Spinner className="size-4" />
                Looking for more shops…
            </Text>
        );
    }

    return (
        <div ref={place} className={cn('space-y-2', { 'mt-3': belowList })} aria-hidden="true" data-test="web-discovery-running">
            <div className="flex items-baseline justify-between gap-3 text-sm">
                <span className="font-medium text-zinc-800 dark:text-white">Looking for more shops…</span>
                <span className="shrink-0 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">{step + 1} / {STEPS.length}</span>
            </div>
            <div className="h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-white/10">
                <div className="h-full rounded-full bg-blue-500 transition-[width] duration-500 dark:bg-blue-400" style={{ width: `${progress}%` }} data-test="web-discovery-bar" />
            </div>
            <Text>
                {STEPS[step]}…
                {data.web.length > 0 && <span className="text-zinc-600 dark:text-zinc-300"> · {data.web.length === 1 ? '1 shop' : `${data.web.length} shops`} found so far</span>}
            </Text>
        </div>
    );
}

/** Whether the list still loads by itself. Skips a turn while nobody can see it. */
function usePolling(place: React.RefObject<HTMLElement | null>, { fastEvery, fastFor, every, for: total }: ShopSuggestionsData['polling']): boolean {
    const [polls, setPolls] = useState(true);

    useEffect(() => {
        const openedAt = Date.now();
        let loading = false;
        let timer: number | undefined;

        const load = (): void => {
            loading = true;
            router.reload({
                ...timedRequest,
                only: ['shopSuggestions'],
                preserveErrors: true,
                onFinish: () => {
                    loading = false;
                },
            });
        };

        const plan = (): void => {
            const elapsed = (Date.now() - openedAt) / 1000;

            if (elapsed >= total) {
                setPolls(false);

                return;
            }

            timer = window.setTimeout(() => {
                if (! loading && isInView(place.current)) {
                    load();
                }

                plan();
            }, (elapsed < fastFor ? fastEvery : every) * 1000);
        };

        plan();

        return (): void => {
            window.clearTimeout(timer);
        };
    }, [place, fastEvery, fastFor, every, total]);

    return polls;
}

function isInView(element: HTMLElement | null): boolean {
    if (element === null || document.hidden) {
        return false;
    }

    const box = element.getBoundingClientRect();

    return box.bottom > 0 && box.right > 0 && box.top < window.innerHeight && box.left < window.innerWidth;
}

/** Percent, slower the longer it takes, and never full. Picks up where it was after a reload of the page. */
function useProgress({ discovery }: ShopSuggestionsData): number {
    const [openedAt] = useState(() => Date.now());
    const [progress, setProgress] = useState(4);

    useEffect(() => {
        const startedAt = discovery.startedSecondsAgo === null ? openedAt : Date.now() - discovery.startedSecondsAgo * 1000;

        const timer = window.setInterval(() => {
            setProgress(Math.round(4 + 91 * (1 - Math.exp(-Math.max(0, Date.now() - startedAt) / 30_000))));
        }, 500);

        return (): void => {
            window.clearInterval(timer);
        };
    }, [discovery, openedAt]);

    return progress;
}
