import type { ReactElement } from 'react';
import { Tooltip } from '@/components/ui/Tooltip';
import { cn } from '@/lib/cn';

/** The shape of `App\Charts\SavingsByMonthSeries::chart()`. */
export type Savings = {
    months: Array<{ short: string; long: string }>;
    /** One per currency. `texts` are the amounts with their currency. */
    series: Array<{ currency: string; label: string; values: number[]; texts: string[] }>;
};

/** In this order: neighbours stay apart for the colour blind, on the light and on the dark card. */
const COLORS = [
    'bg-brand dark:bg-[#7084ff]',
    'bg-savings-strong dark:bg-[#1fa97a]',
    'bg-chart-line dark:bg-[#c98500]',
    'bg-[#8b5cf6] dark:bg-[#9468f8]',
    'bg-alert dark:bg-[#e8478f]',
    'bg-[#0891b2] dark:bg-[#0e9bb3]',
];

/** What the alerts saved per month: grouped bars from zero, one per currency. */
export function SavingsChart({ savings: { months, series } }: { savings: Savings }): ReactElement {
    const ticks = axisTicks(Math.max(0, ...series.flatMap(({ values }) => values)));
    const top = ticks.at(-1) ?? 1;

    return (
        <figure>
            <div role="img" aria-label="Savings by month, over the last twelve months. The numbers are in the table below." className="grid grid-cols-[auto_1fr] gap-x-3 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                <div className="flex flex-col-reverse justify-between text-right">
                    {ticks.map((tick) => <span key={tick} className="flex h-0 items-center justify-end">{tick.toLocaleString('en-US')}</span>)}
                </div>
                <div className="relative h-52 sm:h-72">
                    <div className="absolute inset-0 flex flex-col-reverse justify-between">
                        {ticks.map((tick) => <div key={tick} className={cn('-mt-px h-px', tick === 0 ? 'bg-ink/20' : 'bg-ink/10')} />)}
                    </div>
                    <div className="relative grid h-full grid-cols-12">
                        {months.map((month, index) => (
                            <Tooltip
                                key={month.long}
                                decorative
                                className="contents"
                                content={<MonthDetails month={month.long} series={series} index={index} />}
                            >
                                <div className="flex h-full items-end justify-center gap-0.5 rounded-t-md px-0.5 hover:bg-ink/5 sm:px-2">
                                    {series.map(({ currency, values }, place) => (
                                        <div
                                            key={currency}
                                            className={cn('w-full max-w-6 rounded-t-sm', COLORS[place] ?? 'bg-zinc-400')}
                                            style={{ height: `${(values[index] ?? 0) / top * 100}%` }}
                                        />
                                    ))}
                                </div>
                            </Tooltip>
                        ))}
                    </div>
                </div>
                <div className="col-start-2 mt-2 grid grid-cols-12 text-center whitespace-nowrap">
                    {/* Every third month where twelve do not fit. */}
                    {months.map(({ short, long }, index) => <span key={long} className={cn('flex justify-center', { 'max-md:invisible': index % 3 !== 2 })}><span>{short}</span></span>)}
                </div>
            </div>

            {series.length > 1 && (
                <ul role="list" className="mt-4 flex flex-wrap justify-center gap-4 text-sm text-zinc-600 dark:text-zinc-300" data-test="savings-legend">
                    {series.map(({ currency, label }, place) => (
                        <li key={currency} className="flex items-center gap-2">
                            <span className={cn('size-3 rounded-sm', COLORS[place] ?? 'bg-zinc-400')} aria-hidden="true" />
                            {label}
                        </li>
                    ))}
                </ul>
            )}

            <SavingsTable months={months} series={series} />
        </figure>
    );
}

function MonthDetails({ month, series, index }: { month: string; series: Savings['series']; index: number }): ReactElement {
    return (
        <div className="grid gap-1">
            <p>{month}</p>
            {series.map(({ currency, label, texts }, place) => (
                <p key={currency} className="flex items-center gap-2 font-normal text-zinc-300">
                    <span className={cn('h-0.5 w-3 shrink-0 rounded-full', COLORS[place] ?? 'bg-zinc-400')} />
                    <span className="font-semibold text-white tabular-nums">{texts[index]}</span>
                    {label}
                </p>
            ))}
        </div>
    );
}

/** The same numbers without a pointer: on a phone, with a keyboard, and for a screen reader. */
function SavingsTable({ months, series }: Savings): ReactElement {
    return (
        <details className="mt-4 text-sm">
            <summary className="w-fit cursor-pointer rounded-sm font-medium text-zinc-600 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-300 dark:hover:text-white">Show as a table</summary>
            <table className="mt-3 w-full max-w-md text-left tabular-nums">
                <thead>
                    <tr className="border-b border-ink/10 text-zinc-500 dark:text-zinc-400">
                        <th scope="col" className="py-1.5 pr-4 font-medium">Month</th>
                        {series.map(({ currency, label }) => <th key={currency} scope="col" className="py-1.5 pl-4 text-right font-medium">{label}</th>)}
                    </tr>
                </thead>
                <tbody>
                    {months.map(({ long }, index) => (
                        <tr key={long} className="border-b border-ink/5">
                            <th scope="row" className="py-1.5 pr-4 font-normal">{long}</th>
                            {series.map(({ currency, texts }) => <td key={currency} className="py-1.5 pl-4 text-right">{texts[index]}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </details>
    );
}

/** From zero to just above the highest amount, in about four round steps. */
export function axisTicks(highest: number): number[] {
    if (highest <= 0) {
        return [0, 1];
    }

    const rough = highest / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = ([1, 2, 2.5, 5].find((factor) => factor * power >= rough) ?? 10) * power;

    return Array.from({ length: Math.ceil(highest / step) + 1 }, (_, index) => Number((index * step).toPrecision(12)));
}
