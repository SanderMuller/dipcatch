import { fireEvent, screen, within } from '@testing-library/react';
import { vi } from 'vitest';
import { alertsWith, productWith, shopLink } from '@/test/productPage';
import { renderOnPage } from '@/test/render';
import type { Headline, PageProduct } from '@/types/product-page';
import { AlertsCard } from './AlertsCard';
import { ProductSummary } from './ProductSummary';
import { StatusPills } from './StatusPills';

const show = (change: Partial<PageProduct>): void => {
    renderOnPage(<ProductSummary product={productWith(change)} pills={() => null} />);
};

const showHeadline = (change: Partial<Headline>): string => {
    show({ headline: { ...productWith().headline, ...change } });

    return screen.getByTestId('headline-price').textContent;
};

test('the category leads to the products in it', () => {
    show({ category: { value: 'food.coffee_tea', label: 'Coffee & tea' } });

    expect(screen.getByTestId('product-category-badge').getAttribute('href')).toBe('/app/products?category=food.coffee_tea');
});

test('a product without a category leads to the others without one', () => {
    show({});

    expect(screen.getByTestId('product-category-none').getAttribute('href')).toBe('/app/products?category=none');
    expect(screen.queryByTestId('product-category-suggestion')).toBeNull();
});

test('a category that is still being found says so', () => {
    show({ categorising: true });

    expect(screen.getByTestId('product-category-pending').textContent).toBe('Finding a category…');
    expect(screen.queryByTestId('product-category-none')).toBeNull();
});

test('a suggested category waits for an answer', () => {
    show({ suggestedCategory: 'Coffee & tea' });

    expect(screen.getByTestId('product-category-suggestion').textContent).toContain('Coffee & tea');
});

test('leads with the best value, and names the lowest pack price and its gap', () => {
    const text = showHeadline({
        perUnit: true,
        price: { text: '€5.38 /kg', regular: '€6.00 /kg' },
        pack: { text: '€1.99 for 370 g', estimated: false, aside: null, bundle: null },
        lowest: { line: '€1.69 for 200 g', shop: shopLink('Small'), costsMore: 'That is 57% more per kilo than the best value.' },
    });

    expect(text).toMatch(/^Best value€5\.38 \/kg€6\.00 \/kg€1\.99 for 370 g/);
    expect(screen.getByTestId('lowest-price-note').textContent).toMatch(/^Lowest price: €1\.69 for 200 g at Small\. That is 57% more/);
});

test('a pack price reads as the best price now', () => {
    expect(showHeadline({ unitLine: '500 g · €10.00 /kg' })).toMatch(/^Best price now€5\.00500 g · €10\.00 \/kg·Beanstore/);
    expect(screen.queryByTestId('lowest-price-note')).toBeNull();
});

test.each([
    [{ kind: 'drop', label: 'Was €10.00', percent: 50 } as const, 'active-drop', 'Was €10.0050%'],
    [{ kind: 'below-regular', label: 'below the regular price', percent: 20 } as const, 'below-regular', 'below the regular price20%'],
    [null, 'no-drop', 'No drop right now–'],
])('the change box shows %o', (change, test, text) => {
    showHeadline({ change });

    expect(screen.getByTestId(test).textContent).toBe(text);
});

test('each pill says where the product stands and changes it', () => {
    const onOpenSharing = vi.fn();
    const onToggleTracking = vi.fn();
    const pills = (state: boolean): React.ReactElement => <StatusPills shared={state} active={state} onOpenSharing={onOpenSharing} onToggleTracking={onToggleTracking} />;
    const { unmount } = renderOnPage(pills(true));

    expect([screen.getByTestId('sharing-status').textContent, screen.getByTestId('tracking-toggle').textContent]).toEqual(['Shared', 'Tracking']);
    unmount();

    renderOnPage(pills(false));
    fireEvent.click(screen.getByRole('button', { name: 'Not shared' }));
    fireEvent.click(screen.getByRole('button', { name: 'Paused' }));
    expect(onOpenSharing).toHaveBeenCalledOnce();
    expect(onToggleTracking).toHaveBeenCalledOnce();
});

test('the alerts lead to the form that sets them', () => {
    renderOnPage(<AlertsCard productId="p1" alerts={alertsWith({ note: 'when a price reaches it', others: [{ text: 'or €3.00 drop', pack: '€6.00 /kg' }] })} />);

    expect(screen.getByRole('link', { name: 'Edit alert threshold' }).getAttribute('href')).toBe('/app/products/p1/edit');
    expect(screen.getByTestId('alerts-card').textContent).toMatch(/15% drop \(default\)when a price reaches itor €3\.00 drop \(€6\.00 \/kg\)/);
    expect(screen.queryByTestId('confirming-drop')).toBeNull();
    expect(screen.queryByTestId('recheck-pro-hint')).toBeNull();
});

test('says that a large drop waits for a second reading, and how often each plan checks', () => {
    renderOnPage(<AlertsCard productId="p1" alerts={alertsWith({ confirmingDrop: true, recheckHint: 'Your plan checks each shop every 24 hours.' })} />, { proPitch: { canBuy: true, offersTrial: false, buttonLabel: 'Get Pro' } });

    expect(screen.getByTestId('confirming-drop').textContent).toContain('Confirming a large drop.');
    expect(within(screen.getByTestId('recheck-pro-hint')).getByText('Your plan checks each shop every 24 hours.')).toBeDefined();
});
