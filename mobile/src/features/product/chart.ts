import type { History, HistoryRow } from '../../api/types';

export interface PricePoint {
    at: Date;
    /** Null while no shop had a price: a gap in the line. */
    value: number | null;
    text: string | null;
    shop: string | null;
    alerted: boolean;
}

export interface Spot {
    x: number;
    y: number;
    point: PricePoint;
}

export interface Plot {
    /** One SVG path for each stretch without a gap. */
    lines: { path: string; area: string }[];
    /** Prices between two gaps, which no line can show. */
    dots: Spot[];
    alerts: Spot[];
    /** Every moment, also the ones without a price, to answer a touch. */
    moments: { x: number; y: number | null; point: PricePoint }[];
}

export interface Box {
    width: number;
    height: number;
    padding: number;
}

/** Per unit when the product compares per unit now, else the price of a pack. */
export function isPerUnit(history: History): boolean {
    return history.unit !== null && typeof history.rows.at(-1)?.unit_price === 'number';
}

export function pricePoints(history: History): PricePoint[] {
    const perUnit = isPerUnit(history);

    return history.rows.flatMap((row: HistoryRow) => {
        const at = row.at === null ? Number.NaN : Date.parse(row.at);

        return Number.isNaN(at)
            ? []
            : [
                  {
                      at: new Date(at),
                      value: perUnit ? row.unit_price : row.price,
                      text: perUnit ? row.unit_price_text : row.price_text,
                      shop: perUnit ? row.unit_shop : row.shop,
                      alerted: row.alerted,
                  },
              ];
    });
}

export function summary(points: PricePoint[]): { low: PricePoint; high: PricePoint; last: PricePoint } | null {
    const priced = points.filter((point) => point.value !== null);
    const first = priced[0];

    if (first === undefined) {
        return null;
    }

    return {
        low: priced.reduce((low, point) => (Number(point.value) < Number(low.value) ? point : low), first),
        high: priced.reduce((high, point) => (Number(point.value) > Number(high.value) ? point : high), first),
        last: priced.at(-1) ?? first,
    };
}

export function plot(points: PricePoint[], { width, height, padding }: Box): Plot {
    const values = points.flatMap((point) => (point.value === null ? [] : [point.value]));
    const low = Math.min(...values);
    const high = Math.max(...values);
    const start = points[0]?.at.getTime() ?? 0;
    const duration = (points.at(-1)?.at.getTime() ?? 0) - start;
    const bottom = height - padding;

    // One moment, or one price all the time, has no scale: it goes in the middle.
    const xOf = (at: Date): number =>
        duration === 0 ? width / 2 : padding + ((at.getTime() - start) / duration) * (width - 2 * padding);
    const yOf = (value: number): number =>
        high === low ? height / 2 : bottom - ((value - low) / (high - low)) * (height - 2 * padding);

    const moments = points.map((point) => ({ x: xOf(point.at), y: point.value === null ? null : yOf(point.value), point }));
    const stretches: Spot[][] = [[]];

    for (const { x, y, point } of moments) {
        if (y === null) {
            stretches.push([]);
        } else {
            stretches.at(-1)?.push({ x, y, point });
        }
    }

    return {
        lines: stretches.flatMap((spots) => (spots.length > 1 ? [lineOf(spots, bottom)] : [])),
        dots: stretches.flatMap((spots) => (spots.length === 1 ? spots : [])),
        alerts: stretches.flat().filter((spot) => spot.point.alerted),
        moments,
    };
}

function lineOf(spots: Spot[], bottom: number): { path: string; area: string } {
    const path = spots.map(({ x, y }, index) => `${index === 0 ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');

    return { path, area: `${path}L${spots.at(-1)?.x.toFixed(1)} ${bottom}L${spots[0]?.x.toFixed(1)} ${bottom}Z` };
}

export function nearest(moments: Plot['moments'], x: number): Plot['moments'][number] | undefined {
    return moments.reduce<Plot['moments'][number] | undefined>(
        (best, moment) => (best === undefined || Math.abs(moment.x - x) < Math.abs(best.x - x) ? moment : best),
        undefined,
    );
}
