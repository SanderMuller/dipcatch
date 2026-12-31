import type { ChartField, HistoryRow } from '@/types/product-page';

/** Where the points of a price chart land, in pixels of its box. */

export type Plot = { left: number; right: number; top: number; bottom: number };

export type Point = { x: number; y: number; row: HistoryRow };

const DAY = 86_400_000;

/** Whole days between two dates on the axis; the last ones for years of history. */
const DATE_STEPS = [1, 2, 5, 7, 14, 30, 61, 91, 182, 365, 730];

/** The width one date label needs, with air around it. */
const DATE_SPACING = 80;

export function timeOf(row: HistoryRow): number {
    return Date.parse(row.date);
}

export function timeScale(rows: readonly HistoryRow[], plot: Plot): (time: number) => number {
    const start = rows[0] === undefined ? 0 : timeOf(rows[0]);
    const last = rows.at(-1);
    const span = last === undefined ? 0 : timeOf(last) - start;

    return (time) => plot.left + (span === 0 ? 0 : (time - start) / span) * (plot.right - plot.left);
}

export function valueScale(ticks: readonly number[], plot: Plot): (value: number) => number {
    const low = ticks[0] ?? 0;
    const high = ticks.at(-1) ?? 0;

    return (value) => plot.bottom - (high === low ? 0 : (value - low) / (high - low)) * (plot.bottom - plot.top);
}

/** The runs of readings that have a value. A gap, where no price was known, splits the line. */
export function runs(rows: readonly HistoryRow[], field: ChartField, x: (time: number) => number, y: (value: number) => number): Point[][] {
    const result: Point[][] = [];
    let run: Point[] = [];

    for (const row of rows) {
        const value = row[field];

        if (typeof value === 'number') {
            run.push({ x: x(timeOf(row)), y: y(value), row });
        } else if (run.length > 0) {
            result.push(run);
            run = [];
        }
    }

    return run.length > 0 ? [...result, run] : result;
}

export function linePath(run: readonly Point[]): string {
    return run.map((point, index) => `${index === 0 ? 'M' : 'L'}${point.x.toFixed(2)},${point.y.toFixed(2)}`).join('');
}

export function areaPath(run: readonly Point[], bottom: number): string {
    const first = run[0];
    const last = run.at(-1);

    return first === undefined || last === undefined ? '' : `${linePath(run)}L${last.x.toFixed(2)},${bottom}L${first.x.toFixed(2)},${bottom}Z`;
}

export function nearestRow(rows: readonly HistoryRow[], x: (time: number) => number, pointer: number): number | null {
    let nearest: number | null = null;
    let distance = Infinity;

    rows.forEach((row, index) => {
        const away = Math.abs(x(timeOf(row)) - pointer);

        if (away < distance) {
            nearest = index;
            distance = away;
        }
    });

    return nearest;
}

/** The first reading, then midnights a whole number of days apart: as many as fit. */
export function dateTicks(rows: readonly HistoryRow[], width: number): number[] {
    const first = rows[0];
    const last = rows.at(-1);

    if (first === undefined || last === undefined) {
        return [];
    }

    const start = timeOf(first);
    const end = timeOf(last);
    const days = (end - start) / DAY;
    const room = Math.max(1, Math.floor(width / DATE_SPACING));
    const step = DATE_STEPS.find((candidate) => days / candidate <= room) ?? Math.ceil(days / room);
    const ticks = [start];
    const next = new Date(start);
    next.setHours(0, 0, 0, 0);
    next.setDate(next.getDate() + step);

    // A period that starts late in the day has its second midnight close by.
    if ((next.getTime() - start) / (end - start) * width < DATE_SPACING) {
        next.setDate(next.getDate() + step);
    }

    while (next.getTime() <= end) {
        ticks.push(next.getTime());
        next.setDate(next.getDate() + step);
    }

    return ticks;
}

/** The readings where something changed: without the points that only hold the line until the next one. */
export function readings(rows: readonly HistoryRow[]): HistoryRow[] {
    return rows.filter((row, index) => {
        const next = rows[index + 1];

        return next === undefined || timeOf(next) - timeOf(row) > 1000;
    });
}
