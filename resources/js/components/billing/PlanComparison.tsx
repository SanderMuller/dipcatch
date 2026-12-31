import { CheckIcon, MinusIcon } from '@heroicons/react/16/solid';
import type { ReactElement, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import type { PlanComparisonData, PlanValue } from '@/types/billing';
import { CheckoutButton } from './CheckoutButton';

const buttonClass = 'inline-flex w-full items-center justify-center rounded-full bg-ink px-2 py-2 text-sm font-medium whitespace-nowrap text-paper hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-3';

const linkClass = 'w-full text-center font-medium text-ink underline decoration-line underline-offset-4 hover:text-brand';

type Props = {
    comparison: PlanComparisonData;
    /** `short` is for a phone, where the button sits in a narrow column. */
    label: string;
    short: string;
    yearlyLabel: string;
    className?: string | undefined;
};

/** Free and Pro side by side, row by row, with what Pro adds on each row. */
export function PlanComparison({ comparison, label, short, yearlyLabel, className }: Props): ReactElement {
    const { checkoutUrl, yearlyCheckoutUrl, trialDays } = comparison;

    return (
        <div className={cn('mx-auto', className)}>
            <table className="w-full table-fixed border-separate border-spacing-0 text-left">
                <caption className="sr-only">Free and Pro compared</caption>
                <colgroup>
                    <col className="w-[36%] sm:w-[40%]" />
                    <col className="w-[24%] sm:w-[25%]" />
                    <col className="w-[40%] sm:w-[35%]" />
                </colgroup>
                <thead className="sticky top-[4.75rem] z-10">
                    <tr>
                        <td className="border-b border-ink/10 bg-canvas/90 align-bottom backdrop-blur-sm dark:border-white/10" />
                        <th scope="col" className="border-b border-ink/10 bg-canvas/90 px-3 py-4 align-top backdrop-blur-sm sm:px-6 dark:border-white/10">
                            <p className="text-base font-semibold">Free</p>
                            <p className="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{comparison.freePrice}</p>
                        </th>
                        <th scope="col" className="rounded-t-2xl border-b border-ink/10 bg-soft-yellow/90 px-3 py-4 align-top backdrop-blur-sm sm:px-6 dark:border-white/10 dark:bg-zinc-900/90">
                            <p className="flex flex-wrap items-center gap-2 text-base font-semibold">
                                Pro
                                {trialDays !== null && <Gain>{trialDays} days free</Gain>}
                            </p>
                            <p className="mt-1 flex flex-wrap items-baseline gap-x-1">
                                <span className="text-2xl font-semibold tracking-tight text-brand tabular-nums">{comparison.price}</span>
                                <span className="text-sm font-normal text-zinc-600 dark:text-zinc-400">/ month</span>
                            </p>
                            {comparison.yearlyPrice !== null && <p className="text-sm font-normal text-zinc-600 dark:text-zinc-400">or {comparison.yearlyPrice} a year</p>}
                            {checkoutUrl !== null && (
                                <CheckoutButton url={checkoutUrl} className={cn(buttonClass, 'mt-3')}>
                                    <span className="sm:hidden">{short}</span>
                                    <span className="max-sm:hidden">{label}</span>
                                </CheckoutButton>
                            )}
                        </th>
                    </tr>
                </thead>
                {comparison.sections.map((section) => (
                    <tbody key={section.title}>
                        <tr>
                            <th scope="colgroup" className="pt-8 pb-3 text-sm font-medium whitespace-nowrap text-brand">{section.title}</th>
                            <td />
                            <td className="bg-soft-yellow/60 dark:bg-zinc-900" />
                        </tr>
                        {section.rows.map((row) => (
                            <tr key={row.label}>
                                <th scope="row" className="border-b border-ink/5 py-4 pr-4 text-base font-normal dark:border-white/10">
                                    <span className="font-medium text-ink">{row.label}</span>
                                    <span className="mt-0.5 block text-sm text-zinc-500 max-sm:hidden dark:text-zinc-400">{row.hint}</span>
                                </th>
                                <td className="border-b border-ink/5 px-3 py-4 text-base sm:px-6 sm:text-lg dark:border-white/10">
                                    <Value value={row.free} className="font-medium text-zinc-700 dark:text-zinc-300" />
                                </td>
                                <td className="border-b border-ink/5 bg-soft-yellow/60 px-3 py-4 text-base sm:px-6 sm:text-lg dark:border-white/10 dark:bg-zinc-900">
                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <Value value={row.pro} className="font-semibold text-ink" />
                                        {row.gain !== null && <Gain>{row.gain}</Gain>}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                ))}
                <tfoot>
                    <tr>
                        <td className="pt-6 pr-4 align-top text-sm text-zinc-500 dark:text-zinc-400">VAT included.</td>
                        <td className="px-3 pt-6 align-top sm:px-6" />
                        <td className="rounded-b-2xl bg-soft-yellow/60 px-3 pt-6 pb-6 align-top sm:px-6 dark:bg-zinc-900">
                            {checkoutUrl === null && <p className="rounded-full bg-ink/5 px-3 py-2 text-center text-sm font-medium text-zinc-500">Coming soon</p>}
                            {checkoutUrl !== null && <CheckoutButton url={checkoutUrl} className={cn(buttonClass, 'max-sm:hidden')}>{label}</CheckoutButton>}
                            {yearlyCheckoutUrl !== null && <CheckoutButton url={yearlyCheckoutUrl} className={cn(linkClass, 'mt-3 block text-sm max-sm:hidden')}>{yearlyLabel}</CheckoutButton>}
                        </td>
                    </tr>
                </tfoot>
            </table>

            {/* On a phone the buttons sit full width under the table. */}
            {checkoutUrl !== null && (
                <div className="mt-6 flex flex-col gap-3 sm:hidden">
                    <CheckoutButton url={checkoutUrl} className="flex w-full items-center justify-center rounded-full bg-ink px-4 py-2.5 text-base font-medium text-paper hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{label}</CheckoutButton>
                    {yearlyCheckoutUrl !== null && <CheckoutButton url={yearlyCheckoutUrl} className={cn(linkClass, 'block text-base')}>{yearlyLabel}</CheckoutButton>}
                </div>
            )}
        </div>
    );
}

function Gain({ children }: { children: ReactNode }): ReactElement {
    return <span className="rounded-full bg-savings/15 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-savings-strong">{children}</span>;
}

function Value({ value, className }: { value: PlanValue; className: string }): ReactElement {
    if (typeof value === 'string') {
        return <span className={cn('tabular-nums', className)}>{value}</span>;
    }

    const Icon = value ? CheckIcon : MinusIcon;

    return (
        <>
            <Icon className={cn('size-5', value ? 'text-savings-strong' : 'text-zinc-300 dark:text-zinc-600')} aria-hidden="true" />
            <span className="sr-only">{value ? 'Included' : 'Not included'}</span>
        </>
    );
}
