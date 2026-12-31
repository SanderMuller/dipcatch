import { router } from '@inertiajs/react';
import { act, fireEvent, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { vi } from 'vitest';
import { alertWith, packOf, suggestionWith } from '@/test/alert';
import { shopNamed } from '@/test/addShop';
import { renderOnPage } from '@/test/render';
import type { AlertFormData } from '@/types/alert';
import EditProduct from './edit';

type Props = ComponentProps<typeof EditProduct>;

function openForm(alert: Partial<AlertFormData> = {}, change: Partial<Props> = {}): void {
    renderOnPage(
        <EditProduct
            product={{ id: 'p1', title: 'Coffee', shortTitle: 'Coffee', image: null, imageUrl: null, currency: 'EUR', active: true, priceDisplay: '', category: '' }}
            categoryGroups={[{ label: 'Food', options: [{ value: 'food.coffee_tea', label: 'Coffee & tea' }] }]}
            categoryHelp={null}
            currencies={['EUR', 'USD']}
            pricePer={null}
            shopImages={[]}
            alert={alertWith(alert)}
            {...change}
        />,
    );
}

function save(): Record<string, unknown> {
    const put = vi.spyOn(router, 'put').mockImplementation(() => undefined);
    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));
    expect(put.mock.calls[0]?.[0]).toBe('/app/products/p1');

    return put.mock.calls[0]?.[1] as Record<string, unknown>;
}

test('saves the fields and the alert together', () => {
    openForm({ target: '9' }, { shopImages: [{ url: 'https://a.example/1.jpg', shop: shopNamed('Alpha') }] });

    fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Coffee beans' } });
    fireEvent.change(screen.getByLabelText('Category'), { target: { value: 'food.coffee_tea' } });
    fireEvent.click(screen.getByRole('button', { name: 'Use the photo from Alpha' }));
    fireEvent.click(screen.getByRole('switch', { name: 'Tracking active' }));
    fireEvent.change(screen.getByTestId('unit-target-pack-price'), { target: { value: '8' } });

    // In sight, and for a screen reader.
    expect(screen.getAllByText('Image taken from the shop. Save to keep it.')).toHaveLength(2);
    expect(screen.getByTestId('edit-status').textContent).toBe('Image taken from the shop. Save to keep it.');
    expect(save()).toEqual({
        title: 'Coffee beans',
        image_url: 'https://a.example/1.jpg',
        currency: 'EUR',
        active: false,
        price_display: '',
        category: 'food.coffee_tea',
        // What the field said on load, so the server can tell a choice from a field left alone.
        loaded_category: '',
        alert_state: 'sealed-state',
        unit_price_target: '8',
        pack_shop_id: 'bigshop',
        remove_target: false,
        alert_helper: 'price',
        alert_helper_value: null,
        kept_suggestion: null,
    });
});

test('offers how the price shows only with a price per unit', () => {
    openForm({}, { pricePer: 'per kilo' });

    expect(screen.getByLabelText<HTMLSelectElement>('Show the price as').options[2]?.textContent).toBe('The price per kilo');
    expect(screen.getByText('Shops are always compared on the price per kilo.')).toBeDefined();
});

test('has no price display to choose without a price per unit', () => {
    openForm();

    expect(screen.queryByTestId('product-price-display')).toBeNull();
});

test('a target the field cannot show is removed only when the person says so', () => {
    openForm({ suspended: { notice: 'Your target of €5.50 per kilo is paused.', removal: 'Your target of €5.50 per kilo will be removed when you save.' } });
    expect(screen.getByTestId('suspended-unit-target').textContent).toContain('is paused');

    fireEvent.click(screen.getByRole('button', { name: 'Remove target' }));
    expect(screen.getByTestId('suspended-unit-target').textContent).toContain('will be removed when you save');
    expect(screen.getByTestId('edit-status').textContent).toBe('Target removed. Save changes to keep it.');
    expect(save()).toMatchObject({ remove_target: true, unit_price_target: null });

    fireEvent.click(screen.getByRole('button', { name: 'Keep target' }));
    expect(screen.getByTestId('edit-status').textContent).toBe('Target kept.');
    expect(screen.getByRole('button', { name: 'Remove target' })).toBeDefined();
});

test.each<[string, Partial<AlertFormData>, string]>([
    ['prices per unit', {}, 'unit-target'],
    ['the price of one pack', { unit: 'pack', packs: [], pinnablePacks: [packOf('Bigshop', 1000, 10)] }, 'pack-target'],
    ['nothing to set', { unit: 'pack', packs: [], pinnablePacks: [] }, 'no-pack-to-target'],
])('the alert is %s', (_case, alert, shown) => {
    openForm(alert);

    expect(['unit-target', 'pack-target', 'no-pack-to-target'].filter((test) => screen.queryByTestId(test) !== null)).toEqual([shown]);
});

test('names the unit and today’s best price, and what Pro would add', () => {
    openForm({ today: 'Now €10.00 /kg at Bigshop.', proTeaser: true, suggestion: suggestionWith() });

    expect(screen.getByText(/at the same price per kilo\. Now €10\.00 \/kg at Bigshop\./)).toBeDefined();
    expect(screen.getByTestId('pro-teaser').textContent).toContain('Pro also checks how products like this go on sale.');
});

test('deletes the product only after a yes', () => {
    const destroy = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    const ask = vi.fn(() => false);
    vi.stubGlobal('confirm', ask);
    openForm();

    fireEvent.click(screen.getByRole('button', { name: 'Delete product' }));
    expect(destroy).not.toHaveBeenCalled();

    ask.mockReturnValue(true);
    fireEvent.click(screen.getByRole('button', { name: 'Delete product' }));
    expect(destroy).toHaveBeenCalledWith('/app/products/p1');
});

test('says at each field what is wrong with it', () => {
    openForm();
    const put = vi.spyOn(router, 'put').mockImplementation(() => undefined);
    fireEvent.click(screen.getByRole('button', { name: 'Save changes' }));

    act(() => {
        void put.mock.calls[0]?.[2]?.onError?.({ title: 'Give it a name.', image_url: 'Not an address.', currency: 'Not a currency.', unit_price_target: 'Too low.' });
    });

    for (const message of ['Give it a name.', 'Not an address.', 'Not a currency.', 'Too low.']) {
        expect(screen.getByText(message)).toBeDefined();
    }
    expect(screen.getByLabelText('Title').getAttribute('aria-invalid')).toBe('true');
});
