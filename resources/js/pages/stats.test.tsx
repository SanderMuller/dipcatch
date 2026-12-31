import { screen, within } from '@testing-library/react';
import { axisTicks } from '@/components/stats/SavingsChart';
import { renderOnPage } from '@/test/render';
import Stats from './stats';

const months = Array.from({ length: 12 }, (_, index) => ({ short: `M${index}`, long: `Month ${index}` }));

const series = (currency: string, last: number): { currency: string; label: string; values: number[]; texts: string[] } => {
    const values = months.map((_, index) => index === 11 ? last : 0);

    return { currency, label: `${currency} saved`, values, texts: values.map((value) => `${currency} ${value.toFixed(2)}`) };
};

test('the numbers of the chart are in a table too', () => {
    renderOnPage(<Stats savings={{ months, series: [series('EUR', 3.75), series('USD', 10)] }} recentAlerts={[]} />);

    expect(screen.getByRole('img', { name: /Savings by month/ })).toBeDefined();
    expect(within(screen.getByTestId('savings-legend')).getAllByRole('listitem').map((item) => item.textContent)).toEqual(['EUR saved', 'USD saved']);
    expect(screen.getByText('Month 11').closest('tr')?.textContent).toBe('Month 11EUR 3.75USD 10.00');
    expect(screen.queryByText('Nothing to plot yet')).toBeNull();
});

test('one currency needs no legend', () => {
    renderOnPage(<Stats savings={{ months, series: [series('EUR', 3.75)] }} recentAlerts={[]} />);

    expect(screen.queryByTestId('savings-legend')).toBeNull();
});

test('an account without a drop is told when the chart starts', () => {
    renderOnPage(<Stats savings={null} recentAlerts={[]} />);

    expect(screen.getByText('Nothing to plot yet')).toBeDefined();
    expect(screen.queryByRole('img')).toBeNull();
    expect(screen.queryByText('Recent alerts')).toBeNull();
});

test('an alert leads to its product, with what it saved', () => {
    const alert = { id: 'a', title: 'Coffee beans 1 kg', productId: 'p1', percent: '12.3%', amount: '€1.50', bundle: '2 for €4.00', sentAt: '3 hours ago' };
    renderOnPage(<Stats savings={null} recentAlerts={[alert, { id: 'b', title: 'Gone', productId: null, percent: null, amount: null, bundle: null, sentAt: null }]} />);

    expect(screen.getAllByTestId('recent-alert').map((row) => row.textContent)).toEqual(['Coffee beans 1 kg · 3 hours ago12.3% · €1.50 · 2 for €4.00', 'Gone—']);
    expect(screen.getByRole('link', { name: 'Coffee beans 1 kg' }).getAttribute('href')).toBe('/app/products/p1');
});

test.each([
    [0, [0, 1]],
    [7.05, [0, 2, 4, 6, 8]],
    [8, [0, 2, 4, 6, 8]],
    [0.9, [0, 0.25, 0.5, 0.75, 1]],
    [1234, [0, 500, 1000, 1500]],
])('the axis of %d counts in round steps and reaches past it', (highest, ticks) => {
    expect(axisTicks(highest)).toEqual(ticks);
});
