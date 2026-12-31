import { SparklesIcon } from '@heroicons/react/16/solid';
import { CheckCircleIcon } from '@heroicons/react/24/outline';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Callout } from '@/components/ui/Callout';
import { TextLink } from '@/components/ui/Text';
import { ProBadge, proButtonClass, proCardClass } from '@/components/shell/Pro';
import { cn } from '@/lib/cn';
import { focusAfter } from '@/lib/focus';
import { sendQuietly } from '@/lib/http';
import { route } from '@/lib/routes';
import type { AiPrompt } from '@/types/generated';

/**
 * Offers one AI feature at a place where the person does its work by hand.
 * Nothing is switched on without the click. "Not now" hides only this place.
 * `prompt` comes from `AiPromptPresenter`, which is null where the feature is
 * not offered. Render this component always, also with null: it says that the
 * feature is on after the prompt itself is gone.
 */
export function AiFeaturePrompt({ prompt, className }: { prompt: AiPrompt | null | undefined; className?: string | undefined }): ReactElement | null {
    const [switchedOn, setSwitchedOn] = useState<string | null>(null);
    const [dismissed, setDismissed] = useState(false);
    const [sending, setSending] = useState(false);
    const box = useRef<HTMLDivElement>(null);

    if (switchedOn !== null) {
        return <SwitchedOn text={switchedOn} className={className} />;
    }

    if (prompt === null || prompt === undefined || dismissed) {
        return null;
    }

    const switchOn = (): void => {
        router.post(route('app.ai-prompts.switch-on', { place: prompt.place }), {}, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setSending(true);
            },
            onFinish: () => {
                setSending(false);
            },
            onSuccess: () => {
                setSwitchedOn(prompt.switchedOnText);
            },
        });
    };

    const notNow = (): void => {
        sendQuietly(route('app.ai-prompts.dismiss', { place: prompt.place }));
        // The prompt goes away with the button that has focus.
        focusAfter(box.current);
        setDismissed(true);
    };

    return (
        <div ref={box} className={cn(proCardClass, className)} data-test="ai-feature-prompt" data-place={prompt.place} data-ai-feature={prompt.feature}>
            <div className="flex flex-col gap-3 @xl:flex-row @xl:items-center @xl:justify-between @xl:gap-6">
                <div className="flex min-w-0 flex-col gap-2 @md:flex-row @md:items-start @md:gap-3">
                    <ProBadge className="self-start @md:mt-px" />
                    <p className="text-base text-pretty text-ink sm:text-sm dark:text-zinc-100"><span className="font-semibold">{prompt.heading}</span> {prompt.text}</p>
                </div>
                <div className="flex shrink-0 items-center gap-2 self-start @xl:self-auto">
                    <button type="button" onClick={switchOn} aria-disabled={sending || undefined} className={proButtonClass} data-test="ai-feature-switch-on">
                        <SparklesIcon className="size-4 shrink-0" aria-hidden="true" />
                        Switch on
                    </button>
                    <Button size="sm" variant="ghost" onClick={notNow} data-test="ai-feature-not-now">Not now</Button>
                </div>
            </div>
        </div>
    );
}

/** Focused, so a keyboard or screen reader user lands on the result rather than on the page top. */
function SwitchedOn({ text, className }: { text: string; className?: string | undefined }): ReactElement {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        box.current?.focus();
    }, []);

    return (
        <Callout ref={box} variant="success" icon={CheckCircleIcon} tabIndex={-1} className={className} data-test="ai-feature-on">
            {text} <TextLink href={route('product-features.edit')} className="text-current">Change it in settings</TextLink>
        </Callout>
    );
}
