import { Radio, RadioGroup } from '@headlessui/react';
import { useRef } from 'react';
import type { KeyboardEvent, ReactElement, ReactNode, Ref } from 'react';
import { ErrorText } from '@/components/ui/Field';
import { FocusRegion } from '@/components/ui/FocusRegion';
import { Heading } from '@/components/ui/Text';
import { cn } from '@/lib/cn';
import { focusSoon } from '@/lib/focus';
import type { AlertHelper, Level } from '@/lib/unitTarget';
import { bestUnitPrice, chartLow, cheaperElsewhere, choosePack, chosenPack, currencySymbol, isTarget, levels, money, ownPriceError, perShownUnit, pickTarget, smallerPack, switchHelper, targetOf, typeOwnPrice } from '@/lib/unitTarget';
import type { PackChoice } from '@/types/alert';
import { AlertSuggestion } from './AlertSuggestion';
import { OwnerPackSize } from './OwnerPackSize';
import type { AlertErrors } from './PackTarget';
import type { AlertForm } from './useAlertForm';

const figureClass = 'rounded-md bg-zinc-950/5 px-1.5 py-0.5 font-medium text-zinc-900 tabular-nums dark:bg-white/10 dark:text-white';

const helperNames: AlertHelper[] = ['price', 'percent', 'amount'];

const SUGGESTED = 'suggested';

const OWN_PRICE = 'own';

const radioFocus = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

/** What a group of radios listens to. In the price field they are for the field. */
const RADIO_KEYS = ['Enter', ' ', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'];

/**
 * Set in pack prices, stored as one price per unit that every shop and pack
 * size is held to. The suggested alert is one more choice, placed among the
 * levels by price. The "My own price" row sets the target three ways: a price
 * for the chosen pack, a percentage under today's best, or an amount under the
 * chosen pack's price.
 */
export function UnitTarget({ form, errors, heading = true, className }: { form: AlertForm; errors: AlertErrors; heading?: boolean | undefined; className?: string | undefined }): ReactElement | null {
    const { alert, packs, choice } = form;
    const pack = chosenPack(packs, choice.packShopId);

    if (pack === undefined) {
        return null;
    }

    return (
        <div className={cn('space-y-6', className)} data-test="unit-target">
            {heading && (
                <div>
                    <Heading>Price alert</Heading>
                    <p className="mt-1 max-w-[65ch] text-base/7 text-pretty text-zinc-500 sm:text-sm/6 dark:text-zinc-400">
                        Any shop, any pack size, at the same price per {alert.unitWord}. {alert.today}
                    </p>
                </div>
            )}

            <PackQuestion form={form} pack={pack} />
            <AlertPrices form={form} pack={pack} errors={errors} />
            <FocusRegion className="focus:outline-none"><Summary form={form} pack={pack} /></FocusRegion>
        </div>
    );
}

/** A price per unit in the words of the product page: per item where that reads so. */
function perUnit({ alert }: AlertForm, value: number | null): string {
    return `${money(value === null ? null : perShownUnit(value, alert.itemSize), alert.currency, true)} per ${alert.unitWord}`;
}

/** Also with one size: the chip names the pack the prices below are for. */
function PackQuestion({ form, pack }: { form: AlertForm; pack: PackChoice }): ReactElement {
    const { alert, packs, choice } = form;
    const best = packs[0] ?? pack;
    const cheaper = cheaperElsewhere(packs, pack);

    const choose = (shopId: string): void => {
        form.change(choosePack(choice, packs, shopId));
    };

    return (
        <div>
            <p id="pack-choice-question" tabIndex={-1} className="text-base/7 font-medium text-zinc-900 focus:outline-none sm:text-sm/6 dark:text-white">Which pack do you buy?</p>
            <div role="group" aria-labelledby="pack-choice-question" className="mt-2 flex flex-wrap gap-2">
                {packs.map((option) => {
                    const isChosen = option.shopId === pack.shopId;

                    return (
                        <button
                            key={option.shopId}
                            type="button"
                            aria-pressed={isChosen}
                            onClick={() => {
                                choose(option.shopId);
                            }}
                            className={cn('rounded-full px-3 py-1.5 text-base/6 tabular-nums ring-1 sm:text-sm/6', isChosen ? 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900 dark:ring-white' : 'bg-white text-zinc-700 ring-zinc-950/10 hover:ring-zinc-950/20 dark:bg-white/5 dark:text-zinc-200 dark:ring-white/10')}
                        >
                            {option.pack} <span className={isChosen ? 'opacity-60' : 'text-zinc-500 dark:text-zinc-400'}>· {option.shop}{option.price === null ? '' : ` · ${money(option.price, alert.currency)}`}</span>
                        </button>
                    );
                })}
            </div>

            {/* The pack a person buys is often not the best rate. Said once, with the way to switch, rather than hidden in the levels. */}
            {cheaper > 0 && (
                <p className="mt-3 text-base/7 text-amber-800 sm:text-sm/6 dark:text-amber-300" data-test="unit-target-cheaper-pack">
                    Your {pack.pack} at {pack.shop} costs {perUnit(form, pack.unitPrice)}. The {best.pack} at {best.shop} is {cheaper}% cheaper per {alert.unitWord}.{' '}
                    <button
                        type="button"
                        onClick={() => {
                            choose(best.shopId);
                            // This button goes with the sentence.
                            focusSoon('pack-choice-question');
                        }}
                        className="font-medium underline underline-offset-4"
                    >
                        Use the {best.pack}
                    </button>
                </p>
            )}

            <div className="mt-3">
                <OwnerPackSize key={pack.shopId} form={form} pack={pack} ask={false} />
            </div>
            {alert.strandedSizes.map((owned) => (
                <p key={owned.shopId} className="mt-2 text-base/7 text-zinc-600 sm:text-sm/6 dark:text-zinc-300" data-test="owner-pack-size-stranded">
                    Your size at {owned.shop}, {owned.size}, is not in the unit this product compares in.
                    <button
                        type="button"
                        onClick={() => {
                            form.savePackSize(owned.shopId, '', alert.sizeUnit, () => undefined);
                        }}
                        className="ms-1 text-zinc-500 underline underline-offset-4 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                    >
                        Remove<span className="sr-only"> your size</span>
                    </button>
                </p>
            ))}
        </div>
    );
}

/** One list of choices rather than a grid of cards: the levels and the person's own price are the same decision. */
function AlertPrices({ form, pack, errors }: { form: AlertForm; pack: PackChoice; errors: AlertErrors }): ReactElement {
    const { alert, packs, choice, suggestion } = form;
    const best = packs[0] ?? pack;
    const bestUnit = bestUnitPrice(packs);
    const low = chartLow(packs, alert.history);
    const presets = levels(packs, alert.history);
    const suggestedUnit = suggestion === null || suggestion.checking || suggestion.unitTarget === null ? null : Number(suggestion.unitTarget);
    const isSuggested = suggestedUnit !== null && isTarget(choice, suggestedUnit);
    // The suggestion in its place by price, easiest to reach first.
    const rows: Array<Level & { suggested: boolean }> = [
        ...presets.map((level) => ({ ...level, suggested: false })),
        ...(suggestedUnit === null ? [] : [{ name: SUGGESTED, unit: suggestedUnit, suggested: true }]),
    ].sort((a, b) => b.unit - a.unit);
    const ownPrice = useRef<HTMLInputElement>(null);

    const chosen = (): string | null => {
        if (targetOf(choice) === null) {
            return null;
        }

        return isSuggested ? SUGGESTED : presets.find((level) => isTarget(choice, level.unit))?.name ?? OWN_PRICE;
    };

    const pick = (name: string | null): void => {
        const level = presets.find((preset) => preset.name === name);

        if (name === SUGGESTED) {
            form.applySuggestion();
        } else if (level !== undefined) {
            form.change(pickTarget(choice, packs, level.unit));
        }
    };

    // There is no price to choose until one is typed. A frame later, as the radio takes focus itself.
    const askOwnPrice = (): void => {
        window.requestAnimationFrame(() => {
            ownPrice.current?.focus();
        });
    };

    return (
        <div>
            <p className="text-base/7 font-medium text-zinc-900 sm:text-sm/6 dark:text-white">Alert me when it costs</p>
            {bestUnit !== null && (
                <p className="text-base/7 text-zinc-500 sm:text-sm/6 dark:text-zinc-400" data-test="unit-target-context">
                    Today’s best: <span className={figureClass}>{perUnit(form, bestUnit)}</span>
                    {/* The pack price too, always: the levels below are pack prices. */}
                    {` at ${best.shop}, which is `}<span className={figureClass}>{money(bestUnit * pack.perPack, alert.currency)}</span>
                    {` for your ${pack.pack}.`}
                    {low !== null && ` Lowest on the chart: ${perUnit(form, low)}.`}
                </p>
            )}

            <div className="mt-3 rounded-xl ring-1 ring-zinc-950/10 dark:ring-white/10">
                <RadioGroup value={chosen()} onChange={pick} aria-label="Alert price" className="divide-y divide-zinc-950/5 dark:divide-white/5">
                    {suggestion?.checking === true && (
                        <div aria-busy="true" className="rounded-t-xl px-4 py-3" data-test="unit-target-suggestion-checking"><AlertSuggestion suggestion={suggestion} isChosen={false} /></div>
                    )}

                    {rows.map((row, index) => {
                        const isFirst = index === 0 && suggestion?.checking !== true;

                        return row.suggested && suggestion !== null
                            ? (
                                <PriceRow
                                    key={row.name}
                                    form={form}
                                    pack={pack}
                                    unit={row.unit}
                                    name={row.name}
                                    isChosen={isSuggested}
                                    className={cn('items-start bg-amber-50/70 hover:bg-amber-100/60 dark:bg-amber-400/5 dark:hover:bg-amber-400/10', { 'rounded-t-xl': isFirst })}
                                    dotClassName="mt-0.5"
                                    data-test="unit-target-suggestion"
                                >
                                    <span className="min-w-0 flex-1"><AlertSuggestion suggestion={suggestion} isChosen={isSuggested} /></span>
                                </PriceRow>
                            )
                            : (
                                <PriceRow
                                    key={row.name}
                                    form={form}
                                    pack={pack}
                                    unit={row.unit}
                                    name={row.name}
                                    isChosen={chosen() === row.name}
                                    className={cn('items-center hover:bg-zinc-950/2.5 dark:hover:bg-white/5', { 'rounded-t-xl': isFirst })}
                                >
                                    <span className="min-w-0 flex-1 text-base/6 text-zinc-700 sm:text-sm/6 dark:text-zinc-200">{row.name}</span>
                                </PriceRow>
                            );
                    })}

                    <OwnPrice ref={ownPrice} form={form} pack={pack} isChosen={chosen() === OWN_PRICE} isRefused={errors['unit_price_target'] !== undefined} onAsk={askOwnPrice} />
                </RadioGroup>
                <OwnPriceHelpers form={form} pack={pack} />
            </div>
            <ErrorText id="unit-target-error" className="mt-2">{errors['unit_price_target']}</ErrorText>
            <ErrorText className="mt-2">{errors['pack_shop_id']}</ErrorText>
            <ErrorText className="mt-2">{errors['alert_helper_value']}</ErrorText>
        </div>
    );
}

function Dot({ on, className }: { on: boolean; className?: string | undefined }): ReactElement {
    return (
        <span className={cn('grid size-5 shrink-0 place-items-center rounded-full ring-1 sm:size-4', on ? 'bg-zinc-900 ring-zinc-900 dark:bg-white dark:ring-white' : 'ring-zinc-950/20 dark:ring-white/20', className)}>
            {on && <span className="size-1.5 rounded-full bg-white dark:bg-zinc-900" />}
        </span>
    );
}

function PriceRow({ form, pack, name, unit, isChosen, className, dotClassName, children, ...attributes }: {
    form: AlertForm;
    pack: PackChoice;
    name: string;
    unit: number;
    isChosen: boolean;
    className: string;
    dotClassName?: string | undefined;
    children: ReactNode;
    'data-test'?: string | undefined;
}): ReactElement {
    return (
        <Radio {...attributes} value={name} className={cn('flex w-full cursor-pointer gap-3 px-4 py-3 text-start', radioFocus, className)}>
            <Dot on={isChosen} className={dotClassName} />
            {children}
            <span className="text-end tabular-nums">
                <span className="block text-base/6 font-semibold text-zinc-900 sm:text-sm/6 dark:text-white">{money(unit * pack.perPack, form.alert.currency)}</span>
                <span className="block text-sm/5 text-zinc-600 sm:text-[0.8125rem]/5 dark:text-zinc-400">{perUnit(form, unit)}</span>
            </span>
        </Radio>
    );
}

function helperLabels({ alert }: AlertForm, pack: PackChoice): Record<AlertHelper, string> {
    return {
        price: `Price for my ${pack.pack}`,
        percent: '% under today’s best',
        amount: `${currencySymbol(alert.currency)} under today’s price for my ${pack.pack}`,
    };
}

function OwnPrice({ form, pack, isChosen, isRefused, onAsk, ref }: {
    form: AlertForm;
    pack: PackChoice;
    isChosen: boolean;
    /** The server did not accept it. */
    isRefused: boolean;
    /** Picked with a click or the space bar: the arrow keys only pass by. */
    onAsk: () => void;
    ref: Ref<HTMLInputElement>;
}): ReactElement {
    const { alert, packs, choice } = form;

    return (
        <div className="flex items-center gap-3 px-4 pt-3" data-test="unit-target-own-price">
            <Radio
                value={OWN_PRICE}
                onClick={onAsk}
                onKeyDown={(event: KeyboardEvent) => {
                    if (event.key === ' ') {
                        onAsk();
                    }
                }}
                className={cn('flex min-w-0 flex-1 cursor-pointer items-center gap-3 rounded-sm', radioFocus)}
            >
                <Dot on={isChosen} />
                <span id="unit-target-own-price-label" className="min-w-0 text-base/6 text-zinc-700 sm:text-sm/6 dark:text-zinc-200">My own price</span>
            </Radio>
            <span className="relative w-28">
                <span className={cn('pointer-events-none absolute inset-y-0 flex items-center text-zinc-500 dark:text-zinc-400', choice.helper === 'percent' ? 'end-2.5' : 'start-2.5')}>{choice.helper === 'percent' ? '%' : currencySymbol(alert.currency)}</span>
                <span id="unit-target-own-price-mode" className="sr-only">{helperLabels(form, pack)[choice.helper]}</span>
                <input
                    ref={ref}
                    id="unit-target-own-price"
                    type="text"
                    inputMode="decimal"
                    autoComplete="off"
                    name="unit_target_own_price"
                    value={choice.typed}
                    onChange={(event) => {
                        form.change(typeOwnPrice(choice, packs, event.target.value));
                    }}
                    onKeyDown={(event) => {
                        if (RADIO_KEYS.includes(event.key)) {
                            event.stopPropagation();
                        }
                    }}
                    aria-labelledby="unit-target-own-price-label unit-target-own-price-mode"
                    aria-invalid={isRefused || ownPriceError(choice, packs) !== null}
                    aria-describedby={isRefused ? 'unit-target-helper-error unit-target-error' : 'unit-target-helper-error'}
                    className={cn('w-full rounded-lg bg-white py-1.5 text-end text-base/6 tabular-nums ring-1 ring-zinc-950/10 focus:outline-2 focus:-outline-offset-1 focus:outline-zinc-900 sm:text-sm/6 dark:bg-white/5 dark:ring-white/10 dark:focus:outline-white', choice.helper === 'percent' ? 'ps-2 pe-7' : 'ps-7 pe-2')}
                    data-test="unit-target-pack-price"
                />
            </span>
        </div>
    );
}

/** How the own price is worked out: a question of its own, so not one of the prices above. */
function OwnPriceHelpers({ form, pack }: { form: AlertForm; pack: PackChoice }): ReactElement {
    const { packs, choice } = form;
    const labels = helperLabels(form, pack);

    return (
        <div className="px-4 pt-2 pb-3">
            <RadioGroup
                value={choice.helper}
                onChange={(helper: AlertHelper) => {
                    form.change(switchHelper(choice, packs, helper));
                }}
                aria-label="How to set my own price"
                className="ms-8 flex flex-wrap gap-1.5 sm:ms-7"
                data-test="unit-target-helpers"
            >
                {helperNames.map((helper) => (
                    <Radio
                        key={helper}
                        value={helper}
                        className={cn('cursor-pointer rounded-full px-2.5 py-1 text-sm/5 ring-1', radioFocus, choice.helper === helper ? 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900 dark:ring-white' : 'text-zinc-600 ring-zinc-950/10 hover:ring-zinc-950/20 dark:text-zinc-300 dark:ring-white/10')}
                    >
                        {labels[helper]}
                    </Radio>
                ))}
            </RadioGroup>
            {/* Always rendered, so a screen reader hears the error as it appears. */}
            <p id="unit-target-helper-error" role="alert" className="ms-8 mt-2 text-base/6 text-red-600 empty:mt-0 sm:ms-7 sm:text-sm/6 dark:text-red-400" data-test="unit-target-helper-error">{ownPriceError(choice, packs)}</p>
        </div>
    );
}

/**
 * What is set, in one line: the price per unit, what it comes to for the
 * chosen pack, and for the smallest pack, which alerts at a far lower price.
 */
function Summary({ form, pack }: { form: AlertForm; pack: PackChoice }): ReactElement {
    const { alert, packs, choice } = form;
    const target = targetOf(choice);
    const smallest = smallerPack(packs, pack);

    return (
        <div className="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-base/7 sm:text-sm/6">
            {/* One element for both: one that comes with its text is not announced. */}
            <p aria-live="polite" className={target === null ? 'text-zinc-500 dark:text-zinc-400' : 'text-zinc-600 dark:text-zinc-300'} data-test={target === null ? 'unit-target-none' : 'unit-target-summary'}>
                {target === null
                    ? 'No target: we tell you when the price drops well under its usual price.'
                    : (
                        <>
                            Your alert: <strong className="rounded bg-yellow-100 px-1 font-semibold text-yellow-900 tabular-nums dark:bg-yellow-400/20 dark:text-yellow-200">{perUnit(form, target)}</strong>
                            <span className="tabular-nums"> — {money(target * pack.perPack, alert.currency)} for your {pack.pack}.</span>
                            {smallest !== null && <span className="tabular-nums" data-test="unit-target-smallest"> The {smallest.pack} at {smallest.shop} alerts at {money(target * smallest.perPack, alert.currency)} or less.</span>}
                        </>
                    )}
            </p>
            {target !== null && (
                <button
                    type="button"
                    onClick={() => {
                        form.change(pickTarget(choice, packs, null));
                    }}
                    className="text-zinc-500 underline underline-offset-4 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                >
                    Remove<span className="sr-only"> alert</span>
                </button>
            )}
        </div>
    );
}
