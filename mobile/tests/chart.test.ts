import { isPerUnit, nearest, plot, pricePoints, summary } from '../src/features/product/chart';
import { history, historyRow } from './phone';

const box = { width: 120, height: 100, padding: 10 };

describe('price chart', () => {
    it('draws one line from low to high', () => {
        const points = pricePoints(history([historyRow('2026-12-01T00:00:00Z', 2), historyRow('2026-12-02T00:00:00Z', 4), historyRow('2026-12-03T00:00:00Z', 3)]));

        expect(plot(points, box).lines.map(({ path }) => path)).toEqual(['M10.0 90.0L60.0 10.0L110.0 50.0']);
        expect(plot(points, box).dots).toEqual([]);
    });

    it('leaves a gap where no shop had a price, and shows a price between two gaps as a dot', () => {
        const points = pricePoints(
            history([
                historyRow('2026-12-01T00:00:00Z', 2),
                historyRow('2026-12-02T00:00:00Z', 4),
                historyRow('2026-12-03T00:00:00Z', null),
                historyRow('2026-12-04T00:00:00Z', 3),
                historyRow('2026-12-05T00:00:00Z', null),
            ]),
        );
        const drawn = plot(points, box);

        expect(drawn.lines.map(({ path }) => path)).toEqual(['M10.0 90.0L35.0 10.0']);
        expect(drawn.dots.map(({ x, y }) => [x, y])).toEqual([[85, 50]]);
        expect(nearest(drawn.moments, 58)?.y).toBeNull();
    });

    it('puts a single price in the middle', () => {
        const points = pricePoints(history([historyRow('2026-12-01T00:00:00Z', 2)]));

        expect(plot(points, box).dots.map(({ x, y }) => [x, y])).toEqual([[60, 50]]);
    });

    it('names the lowest, the highest and the last price', () => {
        const points = pricePoints(
            history([historyRow('2026-12-01T00:00:00Z', 9), historyRow('2026-12-02T00:00:00Z', 10), historyRow('2026-12-03T00:00:00Z', 9.5), historyRow('2026-12-04T00:00:00Z', null)]),
        );
        const facts = summary(points);

        expect([facts?.low.text, facts?.high.text, facts?.last.text]).toEqual(['€9.00', '€10.00', '€9.50']);
        expect(summary(pricePoints(history([historyRow('2026-12-04T00:00:00Z', null)])))).toBeNull();
    });

    it('shows the price per unit only when the newest price has one', () => {
        const perUnit = { unit_price: 8, unit_price_text: '€8.00 /kg', unit_shop: 'Shop Two' };
        const rows = [historyRow('2026-12-01T00:00:00Z', 4, perUnit), historyRow('2026-12-02T00:00:00Z', 5, perUnit)];

        expect(pricePoints(history(rows, { unit: 'g', unit_label: '/kg' })).map(({ text, shop }) => [text, shop])).toEqual([
            ['€8.00 /kg', 'Shop Two'],
            ['€8.00 /kg', 'Shop Two'],
        ]);
        expect(isPerUnit(history([...rows, historyRow('2026-12-03T00:00:00Z', 5)], { unit: 'g', unit_label: '/kg' }))).toBe(false);
    });
});
