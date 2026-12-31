import { ArrowUturnLeftIcon, XMarkIcon } from '@heroicons/react/16/solid';
import { SparklesIcon, XMarkIcon as CloseIcon } from '@heroicons/react/20/solid';
import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { CSSProperties, ReactElement } from 'react';
import { Button } from '@/components/ui/Button';
import { Modal, ModalTitle } from '@/components/ui/Modal';
import { Heading, Text } from '@/components/ui/Text';
import { Tooltip } from '@/components/ui/Tooltip';
import { TouchArea } from '@/components/ui/TouchArea';
import { cn } from '@/lib/cn';
import { focusAfter } from '@/lib/focus';
import { route } from '@/lib/routes';
import { besideOthers } from '@/lib/visits';
import type { TrackingIdeaRow, TrackingIdeasData } from '@/types/dashboard';

const options = { ...besideOthers, only: ['trackingIdeas'], preserveScroll: true, preserveState: true };

function mark(idea: string, state: 'done' | 'skipped'): void {
    router.put(route('app.tracking-ideas.update', { idea }), { state }, options);
}

function undo(idea: string): void {
    router.delete(route('app.tracking-ideas.destroy', { idea }), options);
}

/** Hiding and showing take the button that has focus away, so focus moves to what replaces it. */
function setHidden(hidden: boolean): void {
    router.patch(route('app.tracking-ideas.hide'), { hidden }, {
        ...options,
        onSuccess: () => {
            focusSoon(hidden ? '[data-test="tracking-ideas-show"]' : '[data-test="tracking-ideas-browse"]');
        },
    });
}

/** Once the dialog is gone: a closing dialog hands focus back to its trigger. */
function focusSoon(selector: string): void {
    window.setTimeout(() => {
        const target = document.querySelector<HTMLElement>(selector);

        if (target !== null && target.tabIndex < 0) {
            target.setAttribute('tabindex', '-1');
        }

        target?.focus();
    }, 200);
}

/** The checklist of things people buy again and again: a strip with a dialog behind it. */
export function TrackingIdeas({ ideas }: { ideas: TrackingIdeasData }): ReactElement {
    const [browsing, setBrowsing] = useState(false);
    const allHandled = ideas.handled === ideas.total;

    // With the last idea covered the strip goes, and the dialog with it.
    useEffect(() => {
        if (browsing && allHandled) {
            setBrowsing(false);
            focusSoon('main h1');
        }
    }, [browsing, allHandled]);

    return (
        <div>
            {! allHandled && ! ideas.hidden && (
                <div className="flex min-h-10 flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl bg-soft-yellow/50 py-1 pr-1 pl-4 ring-1 ring-chart/25 dark:bg-white/5 dark:ring-white/10" data-test="tracking-ideas">
                    <SparklesIcon className="size-5 shrink-0 text-chart-line" aria-hidden="true" />
                    <p className="text-sm font-medium">What else do you buy again and again?</p>
                    <div className="flex items-center gap-2 text-sm">
                        <Progress ideas={ideas} className="w-24 bg-ink/10" />
                        <p className="text-zinc-600 tabular-nums dark:text-zinc-400" data-test="tracking-ideas-progress">{ideas.handled} of {ideas.total} done</p>
                    </div>
                    <div className="flex items-center gap-1 sm:ml-auto">
                        <Button size="sm" variant="primary" className="rounded-full!" data-test="tracking-ideas-browse" onClick={() => {
                            setBrowsing(true);
                        }}>Browse ideas</Button>
                        <Tooltip content="Hide these ideas">
                            <Button size="sm" variant="ghost" icon={CloseIcon} className="[&_svg]:size-5" aria-label="Hide these ideas" data-test="tracking-ideas-hide" onClick={() => {
                                setHidden(true);
                            }} />
                        </Tooltip>
                    </div>
                </div>
            )}

            {! allHandled && ideas.hidden && (
                <p className="text-base/7 sm:text-sm/6">
                    <button
                        type="button"
                        onClick={() => {
                            setHidden(false);
                        }}
                        className="text-zinc-500 underline-offset-4 hover:text-zinc-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:text-zinc-200"
                        data-test="tracking-ideas-show"
                    >
                        Show ideas for what else to track
                    </button>
                </p>
            )}

            <Modal open={browsing} onClose={() => {
                setBrowsing(false);
            }} className="md:max-w-5xl" data-test="tracking-ideas-dialog">
                <IdeasDialog ideas={ideas} onHide={() => {
                    setBrowsing(false);
                    setHidden(true);
                }} />
            </Modal>
        </div>
    );
}

function IdeasDialog({ ideas, onHide }: { ideas: TrackingIdeasData; onHide: () => void }): ReactElement {
    return (
        <>
            <div className="space-y-4">
                <div className="pe-8">
                    <ModalTitle className="font-semibold! tracking-tight text-balance">What else do you buy again and again?</ModalTitle>
                    <Text as="p" className="mt-1 max-w-[65ch] text-pretty dark:text-zinc-400!">Pick an item to track a product for it. Tick what you already track, and a tracked product ticks its item by itself.</Text>
                </div>

                <div className="flex items-center gap-3 text-base/7 sm:text-sm/6">
                    <Progress ideas={ideas} className="flex-1 bg-ink/5" />
                    <p className="shrink-0 text-zinc-500 tabular-nums dark:text-zinc-400" role="status">{ideas.handled} of {ideas.total} done</p>
                </div>
            </div>

            <div className="@container">
                <div className="grid gap-x-10 gap-y-6 @xl:grid-cols-2 @4xl:grid-cols-3">
                    {ideas.groups.map((group) => (
                        <div key={group.label}>
                            <div className="flex items-baseline justify-between gap-3 text-base/7 sm:text-sm/6">
                                <Heading level={3} className="truncate text-zinc-500! dark:text-zinc-400!">{group.label}</Heading>
                                <p className="shrink-0 text-zinc-500 tabular-nums dark:text-zinc-400">{group.ideas.filter((idea) => idea.state !== 'open').length}/{group.ideas.length}</p>
                            </div>
                            <ul role="list" className="mt-2">
                                {group.ideas.map((idea) => <Idea key={idea.value} idea={idea} />)}
                            </ul>
                        </div>
                    ))}
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-ink/5 pt-4 dark:border-white/10">
                {ideas.skipped.length > 0 && <Skipped ideas={ideas.skipped} />}
                <Button size="sm" variant="ghost" className="ml-auto" onClick={onHide} data-test="tracking-ideas-hide-list">Hide this list</Button>
            </div>
        </>
    );
}

function Idea({ idea }: { idea: TrackingIdeaRow }): ReactElement {
    const isTracked = idea.state === 'tracked';
    const isOpen = idea.state === 'open';

    return (
        <li className="flex items-start gap-3 py-1 text-base/7 sm:text-sm/6" data-test={`tracking-idea-${idea.value}`}>
            <span className="flex h-lh items-center">
                <span className="group inline-grid size-5 grid-cols-1 sm:size-4">
                    <input
                        type="checkbox"
                        name={`tracking_idea_${idea.value}`}
                        checked={! isOpen}
                        disabled={isTracked}
                        onChange={() => {
                            if (isOpen) {
                                mark(idea.value, 'done');
                            } else {
                                undo(idea.value);
                            }
                        }}
                        aria-label={`I track ${idea.label} already`}
                        className="col-start-1 row-start-1 appearance-none rounded-sm border border-zinc-300 bg-white checked:border-savings-strong checked:bg-savings-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-savings-strong disabled:border-zinc-300 disabled:bg-zinc-100 disabled:checked:bg-zinc-100 dark:border-white/10 dark:bg-white/5 dark:checked:border-savings-strong dark:checked:bg-savings-strong dark:disabled:border-white/5 dark:disabled:bg-white/10 dark:disabled:checked:bg-white/10 forced-colors:appearance-auto"
                    />
                    <svg viewBox="0 0 14 14" fill="none" aria-hidden="true" className="pointer-events-none col-start-1 row-start-1 size-7/8 self-center justify-self-center stroke-white group-not-has-checked:opacity-0 group-has-disabled:stroke-zinc-950/25 dark:not-group-has-disabled:stroke-zinc-950 dark:group-has-disabled:stroke-white/25">
                        <path d="M3 8L6 11L11 3.5" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                </span>
            </span>

            <div className="min-w-0 flex-1">
                {isOpen
                    ? <Link href={route('app.products.create', {}, { idea: idea.value })} className="underline-offset-4 hover:underline">{idea.label}</Link>
                    : <p className="text-zinc-500 line-through decoration-zinc-400 dark:text-zinc-400 dark:decoration-zinc-500">{idea.label}</p>}
            </div>

            {isTracked && <p className="shrink-0 text-savings-strong">Tracked</p>}
            {isOpen && (
                <Tooltip content="Not for me">
                    <button type="button" aria-label={`${idea.label} is not for me`} className="relative flex h-lh shrink-0 items-center rounded-sm px-1 text-zinc-500 hover:text-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:text-zinc-200" onClick={(event) => {
                        focusAfter(event.currentTarget.closest('li'));
                        mark(idea.value, 'skipped');
                    }}>
                        <XMarkIcon className="size-4 shrink-0" aria-hidden="true" />
                        <TouchArea />
                    </button>
                </Tooltip>
            )}
        </li>
    );
}

function Skipped({ ideas }: { ideas: TrackingIdeasData['skipped'] }): ReactElement {
    return (
        <div className="flex flex-wrap items-center gap-2 text-base/7 sm:text-sm/6" data-test="tracking-ideas-skipped">
            <p className="text-zinc-500 dark:text-zinc-400">Not for me:</p>
            <ul role="list" className="flex flex-wrap gap-2">
                {ideas.map((idea) => (
                    <li key={idea.value} className="flex items-center gap-1 rounded-full bg-ink/5 py-0.5 pr-0.5 pl-3 text-zinc-600 dark:bg-white/10 dark:text-zinc-300">
                        {idea.label}
                        <button type="button" aria-label={`Put ${idea.label} back on the list`} className="relative flex size-6 items-center justify-center rounded-full text-zinc-500 hover:bg-ink/5 hover:text-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-400 dark:hover:bg-white/10 dark:hover:text-zinc-200" onClick={(event) => {
                            focusAfter(event.currentTarget.closest('li'));
                            undo(idea.value);
                        }}>
                            <ArrowUturnLeftIcon className="size-4 shrink-0" aria-hidden="true" />
                            <TouchArea />
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function Progress({ ideas, className }: { ideas: TrackingIdeasData; className: string }): ReactElement {
    const style = { '--progress': `${Math.round(ideas.handled / ideas.total * 100)}%` } as CSSProperties;

    return (
        <div className={cn('h-1.5 overflow-hidden rounded-full dark:bg-white/10', className)} aria-hidden="true">
            <div className="h-full w-(--progress) rounded-full bg-savings" style={style} />
        </div>
    );
}
