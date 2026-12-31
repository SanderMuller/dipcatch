import { screen } from '@testing-library/react';
import { renderOnPage } from '@/test/render';
import type { PlanComparisonData } from '@/types/billing';
import Pro from './pro';

const comparison: PlanComparisonData = { sections: [], freePrice: '€0', price: '€4.99', yearlyPrice: '€39.00', trialDays: 14, checkoutUrl: '/billing/checkout', yearlyCheckoutUrl: '/billing/checkout/yearly' };

const limits = { freeShops: 4, pro: { products: 250, recheckHours: 6, historyDays: 365 } };

test('checkout is one click away', () => {
    renderOnPage(<Pro {...limits} comparison={comparison} />);

    const button = screen.getByTestId('pro-page-cta') as HTMLButtonElement;
    expect(button.textContent).toBe('Start 14-day trial, then €4.99 a month');
    expect(button.form?.getAttribute('action')).toBe('/billing/checkout');
    expect(screen.getByRole('heading', { level: 1, name: 'Catch every good price, at every shop' })).toBeDefined();
    expect(screen.getByRole('region', { name: 'Free and Pro, side by side' })).toBeDefined();
});

test('it promises a former subscriber no free trial', () => {
    renderOnPage(<Pro {...limits} comparison={{ ...comparison, trialDays: null }} />);

    expect(screen.getByTestId('pro-page-cta').textContent).toBe('Upgrade to Pro: €4.99 a month');
    expect(document.body.textContent).not.toMatch(/trial|days free/);
});

test('it sells nothing while Pro cannot be bought', () => {
    const { container } = renderOnPage(<Pro {...limits} comparison={{ ...comparison, trialDays: null, checkoutUrl: null, yearlyCheckoutUrl: null }} />);

    expect(screen.getByText('Pro is not on sale yet.')).toBeDefined();
    expect(container.querySelector('form')).toBeNull();
});
