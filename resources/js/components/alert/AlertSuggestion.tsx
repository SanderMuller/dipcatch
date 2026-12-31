import { LightBulbIcon } from '@heroicons/react/16/solid';
import type { ReactElement } from 'react';
import { AiFeaturePrompt } from '@/components/ai/AiFeaturePrompt';
import { Spinner } from '@/components/ui/Spinner';
import { Text, TextLink } from '@/components/ui/Text';
import { route } from '@/lib/routes';
import type { AlertFormData, SuggestedAlert } from '@/types/alert';

/** The suggested alert as a row among the prices of `<UnitTarget>`. Inside a button, so phrasing content only. */
export function AlertSuggestion({ suggestion, isChosen }: { suggestion: SuggestedAlert; isChosen: boolean }): ReactElement {
    if (suggestion.checking) {
        return (
            <span className="flex items-center gap-2 text-base/6 text-zinc-600 sm:text-sm/6 dark:text-zinc-400">
                <Spinner />
                Checking how products like this go on sale…
            </span>
        );
    }

    return (
        <>
            <span className="flex flex-wrap items-center gap-2 text-base/6 font-medium text-zinc-900 sm:text-sm/6 dark:text-white">
                Suggested alert
                <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs/5 font-medium text-amber-900 tabular-nums dark:bg-amber-400/15 dark:text-amber-200">{suggestion.depth}% under normal</span>
            </span>
            {(suggestion.insight !== null || suggestion.promotion !== null) && (
                <span className="mt-1 flex max-w-[65ch] gap-2 text-sm/5 text-pretty text-zinc-900 dark:text-white" data-test="alert-suggestion-reason">
                    <LightBulbIcon className="mt-0.5 size-4 shrink-0 text-chart-line dark:text-chart" aria-hidden="true" />
                    <span>{[suggestion.promotion, suggestion.insight].filter((part) => part !== null).join(' ')}</span>
                </span>
            )}
            {isChosen && suggestion.detail !== '' && (
                <span className="mt-1 block max-w-[65ch] text-sm/5 text-pretty text-zinc-500 dark:text-zinc-400" data-test="alert-suggestion-detail">{suggestion.detail}</span>
            )}
        </>
    );
}

/** What the AI shop check would add: its switch, or the plans for an account that has no Pro. */
export function AlertAiHelp({ alert }: { alert: AlertFormData }): ReactElement {
    return (
        <>
            <AiFeaturePrompt prompt={alert.aiPrompt} className="mt-3 max-w-2xl" />
            {alert.proTeaser && (
                <Text size="sm" className="mt-3 max-w-2xl text-zinc-500! dark:text-zinc-400!" data-test="pro-teaser">
                    Pro also checks how products like this go on sale. <TextLink href={route('app.billing')}>Compare plans</TextLink>
                </Text>
            )}
        </>
    );
}
