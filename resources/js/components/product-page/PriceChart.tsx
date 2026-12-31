import { useId, useLayoutEffect, useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent, ReactElement, ReactNode, RefObject } from 'react';
import { cn } from '@/lib/cn';
import type { ChartField, HistoryLine, HistoryRow, PriceHistory } from '@/types/product-page';
import { areaPath, dateTicks, linePath, nearestRow, readings, runs, timeOf, timeScale, valueScale } from './chartGeometry';
import type { Plot, Point } from './chartGeometry';

type Size = { width: number; height: number };

type Money = (value: number) => string;

const dayFormat = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric' });
const momentFormat = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });

/** Room for the dates under the plot. */
const DATES_HEIGHT = 40;

/** One line of a product's price history, with the last alert and today's price marked on it. */
export function PriceChart({ history, field, line }: { history: PriceHistory; field: ChartField; line: HistoryLine }): ReactElement {
    const box = useRef<HTMLDivElement>(null);
    const size = useSize(box);
    const summaryId = useId();
    const [active, setActive] = useState<{ index: number; y: number } | null>(null);
    const { rows } = history;
    const format = moneyFormat(history.currency, line.decimals);
    const plot = plotIn(size, line.ticks.map(format), history.hasNotified);
    const x = timeScale(rows, plot);
    const y = valueScale(line.ticks, plot);
    const segments = runs(rows, field, x, y);
    const points = segments.flat();
    const alerts = points.filter((point) => point.row[field === 'unit' ? 'notifiedUnit' : 'notified'] !== undefined);
    const now = points.filter((point) => point.row[field === 'unit' ? 'nowUnit' : 'now'] !== undefined).at(-1);
    const lastAlert = alerts.at(-1);
    const activeRow = active === null ? undefined : rows[active.index];

    const follow = (event: PointerEvent<HTMLDivElement>): void => {
        const bounds = event.currentTarget.getBoundingClientRect();
        const index = nearestRow(rows, x, event.clientX - bounds.left);
        setActive(index === null ? null : { index, y: event.clientY - bounds.top });
    };

    const step = (event: KeyboardEvent<HTMLDivElement>): void => {
        const index = indexForKey(event.key, active?.index ?? null, rows.length);

        if (index === undefined) {
            return;
        }

        event.preventDefault();
        setActive(index === null ? null : { index, y: plot.top });
    };

    return (
        <>
            <div
                ref={box}
                role="group"
                tabIndex={0}
                aria-label="Price chart. Use the arrow keys to read each point."
                aria-describedby={summaryId}
                onPointerMove={follow}
                onPointerDown={follow}
                onPointerLeave={(event) => {
                    // A finger leaves as soon as it lifts. Its point stays, until a tap elsewhere.
                    if (event.pointerType !== 'touch') {
                        setActive(null);
                    }
                }}
                onKeyDown={step}
                onBlur={() => {
                    setActive(null);
                }}
                className="relative mt-4 h-72 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:h-80 min-[112.5rem]:h-120"
                data-test={`price-history-chart-${field}`}
            >
                <svg width={size.width} height={size.height} className="absolute inset-0 block" aria-hidden="true">
                    <Axes rows={rows} ticks={line.ticks} plot={plot} x={x} y={y} format={format} />
                    {segments.map((run) => (
                        <g key={run[0]?.row.date}>
                            <path d={areaPath(run, plot.bottom)} className="fill-chart/15 dark:fill-chart/20" />
                            <path d={linePath(run)} className="fill-none stroke-chart-line" strokeWidth="2" strokeLinejoin="round" />
                        </g>
                    ))}
                    {activeRow !== undefined && <line x1={x(timeOf(activeRow))} x2={x(timeOf(activeRow))} y1={plot.top} y2={plot.bottom} className="stroke-ink/50" strokeDasharray="4 4" />}
                    {now !== undefined && <Dot point={now} className="fill-chart-line" />}
                    {/* After the point for now, so an alert moments before now stays on top. */}
                    {alerts.map((point) => <Dot key={point.row.date} point={point} className="fill-alert" />)}
                </svg>
                {lastAlert !== undefined && line.notified !== null && (
                    <PointLabel point={lastAlert} box={size} placement="above" data-test={`notified-callout-${field}`}>
                        <p className="text-xs font-medium text-alert-strong">Notified</p>
                        <p className="text-sm font-semibold whitespace-nowrap tabular-nums">{line.notified}</p>
                    </PointLabel>
                )}
                {/* Where the line ends: today's value, so a jump at the right edge reads as news, not as a line cut off. */}
                {now !== undefined && line.now !== null && (
                    <PointLabel point={now} box={size} placement="below-left" data-test={`now-callout-${field}`}>
                        <p className="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                            Now
                            {line.now.dropToday !== null && (
                                <span className="text-savings-strong dark:text-savings">{' '}<span aria-hidden="true">· ↓</span> {line.now.dropToday}% lower today</span>
                            )}
                        </p>
                        <p className="text-sm font-semibold whitespace-nowrap tabular-nums">{line.now.text}</p>
                    </PointLabel>
                )}
                {history.hasNotified && (
                    <div className="pointer-events-none absolute inset-x-0 top-3 flex flex-wrap justify-center gap-x-5 gap-y-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <LegendItem label={field === 'unit' ? 'Best value' : 'Lowest price'} className="bg-chart-line" />
                        <LegendItem label="Notified" className="bg-alert" />
                    </div>
                )}
                {active !== null && activeRow !== undefined && (
                    <ChartTooltip history={history} field={field} row={activeRow} left={x(timeOf(activeRow))} top={active.y} box={size} />
                )}
            </div>
            <p id={summaryId} className="sr-only">{summaryOf(history, field, line, format)}</p>
            <HistoryTable history={history} field={field} />
        </>
    );
}

/** The size of the box on screen; a guess until the browser has laid it out. */
function useSize(box: RefObject<HTMLDivElement | null>): Size {
    const [size, setSize] = useState<Size>({ width: 640, height: 320 });

    useLayoutEffect(() => {
        const element = box.current;

        if (element === null) {
            return undefined;
        }

        const measure = (): void => {
            const { width, height } = element.getBoundingClientRect();

            if (width > 0 && height > 0) {
                setSize({ width, height });
            }
        };
        const observer = new ResizeObserver(measure);
        measure();
        observer.observe(element);

        return (): void => {
            observer.disconnect();
        };
    }, [box]);

    return size;
}

/** The room the figures at the left need, and the legend and a label above the highest point. */
function plotIn(size: Size, labels: readonly string[], hasNotified: boolean): Plot {
    const longest = Math.max(0, ...labels.map((label) => label.length));

    return {
        left: 20 + longest * 6.5,
        right: size.width - 13,
        top: hasNotified ? 52 : 20,
        bottom: size.height - DATES_HEIGHT,
    };
}

function moneyFormat(currency: string, decimals: number): Money {
    const formatter = new Intl.NumberFormat(undefined, { style: 'currency', currency, ...(decimals > 2 ? { maximumFractionDigits: decimals } : {}) });

    return (value) => formatter.format(value);
}

/** Undefined for a key the chart does not use, null to close the reading. */
function indexForKey(key: string, current: number | null, count: number): number | null | undefined {
    switch (key) {
        case 'ArrowLeft':
            return Math.max(0, (current ?? count) - 1);
        case 'ArrowRight':
            return Math.min(count - 1, (current ?? -1) + 1);
        case 'Home':
            return 0;
        case 'End':
            return count - 1;
        case 'Escape':
            return current === null ? undefined : null;
        default:
            return undefined;
    }
}

function Axes({ rows, ticks, plot, x, y, format }: {
    rows: readonly HistoryRow[];
    ticks: readonly number[];
    plot: Plot;
    x: (time: number) => number;
    y: (value: number) => number;
    format: Money;
}): ReactElement {
    return (
        <>
            {ticks.map((tick) => (
                <g key={tick}>
                    <line x1={plot.left} x2={plot.right} y1={y(tick)} y2={y(tick)} className="stroke-ink/5" />
                    <text x={plot.left - 12} y={y(tick)} textAnchor="end" dominantBaseline="central" className="fill-zinc-400 text-xs tabular-nums">{format(tick)}</text>
                </g>
            ))}
            <line x1={plot.left} x2={plot.right} y1={plot.bottom} y2={plot.bottom} className="stroke-ink/10" />
            {dateTicks(rows, plot.right - plot.left).map((time) => (
                <text key={time} x={x(time)} y={plot.bottom + 20} textAnchor="middle" dominantBaseline="central" className="fill-zinc-400 text-xs">{dayFormat.format(time)}</text>
            ))}
        </>
    );
}

function Dot({ point, className }: { point: Point; className: string }): ReactElement {
    return <circle cx={point.x} cy={point.y} r="5" strokeWidth="3" className={cn('stroke-paper dark:stroke-zinc-900', className)} />;
}

function LegendItem({ label, className }: { label: string; className: string }): ReactElement {
    return (
        <span className="flex items-center gap-2">
            <span className={cn('size-2.5 rounded-full', className)} />
            {label}
        </span>
    );
}

/** A label on a point, without a hover. Kept inside the chart's box. */
function PointLabel({ point, box, placement, children, 'data-test': test }: {
    point: Point;
    box: Size;
    /** `below-left` is under the end of the line, where only the fill is, so it hides none of the line. */
    placement: 'above' | 'below-left';
    children: ReactNode;
    'data-test': string;
}): ReactElement {
    const label = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const element = label.current;

        if (element === null) {
            return;
        }

        const { offsetWidth: width, offsetHeight: height } = element;
        const left = placement === 'above' ? point.x - width / 2 : point.x - width - 8;
        const top = placement === 'above' ? point.y - height - 13 : point.y + 10;
        element.style.left = `${Math.min(Math.max(left, 4), box.width - width - 4)}px`;
        element.style.top = `${Math.min(Math.max(top, 0), box.height - height)}px`;
    });

    return (
        <div ref={label} className="pointer-events-none absolute rounded-lg bg-paper px-2.5 py-1.5 shadow-lg ring-1 shadow-ink/10 ring-line dark:shadow-none" data-test={test}>
            {children}
        </div>
    );
}

type Reading = { label: string; value: string };

/** What the chart says about one point, the line that is shown first. */
function readingOf(history: PriceHistory, field: ChartField, row: HistoryRow): Reading[] {
    const { currency, perUnit, lines } = history;
    const price = typeof row.price === 'number' ? moneyFormat(currency, lines.price.decimals)(row.price) : null;
    const unit = typeof row.unit === 'number' && lines.unit !== null ? moneyFormat(currency, lines.unit.decimals)(row.unit) : null;
    const pack = { label: 'Lowest price', value: price };
    const best = { label: `Best value ${perUnit ?? ''}`.trim(), value: unit };
    const readingsInOrder = [
        { label: 'Shop', value: (field === 'unit' ? row.unitShop : row.shop) ?? null },
        ...(field === 'unit' ? [best, pack] : [pack, best]),
        { label: 'Deal', value: row.bundle ?? null },
        { label: 'Notified', value: row.notified === undefined ? null : moneyFormat(currency, lines.price.decimals)(row.notified) },
    ];

    return readingsInOrder.filter((reading): reading is Reading => reading.value !== null);
}

function ChartTooltip({ history, field, row, left, top, box }: { history: PriceHistory; field: ChartField; row: HistoryRow; left: number; top: number; box: Size }): ReactElement {
    const panel = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const element = panel.current;

        if (element === null) {
            return;
        }

        const { offsetWidth: width, offsetHeight: height } = element;
        const beside = left + 15 + width > box.width ? left - width - 15 : left + 15;
        element.style.left = `${Math.max(0, beside)}px`;
        element.style.top = `${Math.max(0, Math.min(top, box.height - height))}px`;
    });

    return (
        <div ref={panel} role="status" className="pointer-events-none absolute z-10 flex max-w-72 flex-col overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-500 dark:bg-zinc-700" data-test="price-history-tooltip">
            <div className="border-b border-zinc-200 bg-zinc-50 p-2 text-xs font-medium text-zinc-800 dark:border-zinc-500 dark:bg-zinc-600 dark:text-zinc-100">{momentFormat.format(timeOf(row))}</div>
            {readingOf(history, field, row).map(({ label, value }) => (
                <div key={label} className="flex items-center justify-between gap-4 p-2 text-xs text-zinc-500 dark:text-zinc-300">
                    <span className="text-zinc-800 dark:text-white">{label}</span>
                    <span className="tabular-nums">{value}</span>
                </div>
            ))}
        </div>
    );
}

function summaryOf(history: PriceHistory, field: ChartField, line: HistoryLine, format: Money): string {
    const values = history.rows.map((row) => row[field]).filter((value): value is number => typeof value === 'number');
    const range = values.length === 0 ? '' : ` Between ${format(Math.min(...values))} and ${format(Math.max(...values))} in this period.`;

    return `${line.now === null ? 'No price now.' : `Now ${line.now.text}.`}${range}`;
}

/** The same readings for who cannot see the chart. */
function HistoryTable({ history, field }: { history: PriceHistory; field: ChartField }): ReactElement {
    return (
        <div className="sr-only"><table>
            <caption>Price history</caption>
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Reading</th>
                </tr>
            </thead>
            <tbody>
                {readings(history.rows).map((row) => {
                    const values = readingOf(history, field, row);

                    return (
                        <tr key={row.date}>
                            <th scope="row">{momentFormat.format(timeOf(row))}</th>
                            <td>{values.some(({ label }) => label !== 'Shop') ? values.map(({ label, value }) => `${label}: ${value}`).join(', ') : 'No price'}</td>
                        </tr>
                    );
                })}
            </tbody>
        </table></div>
    );
}
