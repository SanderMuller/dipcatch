import type { HistoryRow } from '@/types/product-page';
import { areaPath, dateTicks, linePath, nearestRow, readings, runs, timeOf, timeScale, valueScale } from './chartGeometry';

const plot = { left: 100, right: 300, top: 0, bottom: 200 };

const row = (date: string, price: number | null): HistoryRow => ({ date, price });

const days = (count: number): HistoryRow[] => [row('2026-01-01T12:00:00Z', 1), row(new Date(Date.UTC(2026, 0, 1 + count, 12)).toISOString(), 1)];

test('places readings by their time and value', () => {
    const rows = [row('2026-01-01T00:00:00Z', 0), row('2026-01-02T00:00:00Z', 5), row('2026-01-05T00:00:00Z', 10)];
    const x = timeScale(rows, plot);
    const y = valueScale([0, 5, 10], plot);

    expect(rows.map((reading) => [x(timeOf(reading)), y(reading.price ?? 0)])).toEqual([[100, 200], [150, 100], [300, 0]]);
});

test('one reading, or one tick, does not divide by zero', () => {
    const only = row('2026-01-01T00:00:00Z', 5);

    expect(timeScale([only], plot)(timeOf(only))).toBe(100);
    expect(valueScale([5], plot)(5)).toBe(200);
});

test('a reading without a price breaks the line', () => {
    const rows = [row('2026-01-01T00:00:00Z', 1), row('2026-01-02T00:00:00Z', null), row('2026-01-03T00:00:00Z', 2), row('2026-01-04T00:00:00Z', 3)];
    const parts = runs(rows, 'price', timeScale(rows, plot), (value) => value);

    expect(parts.map((part) => part.map((point) => point.row.price))).toEqual([[1], [2, 3]]);
});

test('the fill closes down to the axis', () => {
    const run = [{ x: 0, y: 10, row: row('2026-01-01T00:00:00Z', 1) }, { x: 20, y: 30, row: row('2026-01-02T00:00:00Z', 1) }];

    expect(linePath(run)).toBe('M0.00,10.00L20.00,30.00');
    expect(areaPath(run, 50)).toBe('M0.00,10.00L20.00,30.00L20.00,50L0.00,50Z');
    expect(areaPath([], 50)).toBe('');
});

test('the pointer reads the nearest reading', () => {
    const rows = [row('2026-01-01T00:00:00Z', 1), row('2026-01-02T00:00:00Z', 1), row('2026-01-05T00:00:00Z', 1)];
    const x = timeScale(rows, plot);

    expect([0, 130, 226, 999].map((pointer) => nearestRow(rows, x, pointer))).toEqual([0, 1, 2, 2]);
    expect(nearestRow([], x, 10)).toBeNull();
});

test.each([[1, 1000], [30, 1000], [90, 1000], [90, 240], [2000, 600]])('%i days get dates that fit in %i pixels', (count, width) => {
    const ticks = dateTicks(days(count), width);

    expect(ticks[0]).toBe(Date.UTC(2026, 0, 1, 12));
    expect(ticks.length).toBeLessThanOrEqual(Math.floor(width / 80) + 1);
    expect(ticks.length).toBeGreaterThan(1);
});

test('the second date keeps its distance when the period starts late in the day', () => {
    const start = new Date(2026, 0, 1, 23).getTime();
    const ticks = dateTicks([row(new Date(start).toISOString(), 1), row(new Date(start + 5 * 86_400_000).toISOString(), 1)], 600);

    expect(((ticks[1] ?? 0) - start) / (5 * 86_400_000) * 600).toBeGreaterThanOrEqual(80);
});

test('the point that only holds the line until the next one is not a reading', () => {
    const rows = [row('2026-01-01T00:00:00Z', 1), row('2026-01-02T23:59:59Z', 1), row('2026-01-03T00:00:00Z', 2)];

    expect(readings(rows).map((reading) => reading.date)).toEqual(['2026-01-01T00:00:00Z', '2026-01-03T00:00:00Z']);
});
