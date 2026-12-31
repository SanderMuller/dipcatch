import { router } from '@inertiajs/react';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import { alertWith, packOf, suggestionWith } from '@/test/alert';
import { answerWith, renderOnPage } from '@/test/render';
import type { AlertFormData } from '@/types/alert';
import { PackTarget } from './PackTarget';
import { UnitTarget } from './UnitTarget';
import { useAlertForm } from './useAlertForm';

let sent: Record<string, unknown> = {};

/** The fields as a page has them: with a save, and with new props when the server answers. */
function Fields({ alert, next }: { alert: AlertFormData; next?: AlertFormData | undefined }): ReactElement {
    const [shown, setShown] = useState(alert);
    const [status, setStatus] = useState('');
    const form = useAlertForm(shown, setStatus, ' Save changes to keep it.');

    if (form === null) {
        return <></>;
    }

    return (
        <>
            <div role="status">{status}</div>
            {shown.packs.length > 0 ? <UnitTarget form={form} errors={{}} /> : <PackTarget form={form} errors={{}} />}
            <button
                type="button"
                onClick={() => {
                    sent = form.payload();
                }}
            >
                Save
            </button>
            <button
                type="button"
                onClick={() => {
                    setShown(next ?? alert);
                }}
            >
                Reload
            </button>
        </>
    );
}

function saved(): Record<string, unknown> {
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    return sent;
}

function ownPrice(): HTMLInputElement {
    return screen.getByTestId<HTMLInputElement>('unit-target-pack-price');
}

function statusText(): string {
    return screen.getByRole('status').textContent;
}

test('an untouched form sends back what it was loaded with', () => {
    renderOnPage(<Fields alert={alertWith({ target: '9.5' })} />);

    expect(saved()).toEqual({
        alert_state: 'sealed-state',
        unit_price_target: '9.5',
        pack_shop_id: 'bigshop',
        remove_target: false,
        alert_helper: 'price',
        alert_helper_value: null,
        kept_suggestion: null,
    });
});

test('a price for my pack, with a comma, is stored per kilo and shown for the smallest pack', () => {
    renderOnPage(<Fields alert={alertWith()} />);
    expect(screen.getByTestId('unit-target-none').textContent).toContain('No target');

    fireEvent.change(ownPrice(), { target: { value: '8,00' } });

    expect(saved()).toMatchObject({ unit_price_target: '8', alert_helper: 'price' });
    expect(screen.getByTestId('unit-target-summary').textContent).toContain('€8.00 per kilo — €8.00 for your 1000 g.');
    expect(screen.getByTestId('unit-target-smallest').textContent).toContain('The 250 g at Smallshop alerts at €2.00 or less.');

    fireEvent.click(screen.getByRole('button', { name: 'Remove alert' }));
    expect(saved()).toMatchObject({ unit_price_target: null });
});

test('another pack keeps the price per kilo and changes what it comes to', () => {
    renderOnPage(<Fields alert={alertWith({ target: '8' })} />);

    fireEvent.click(screen.getByRole('button', { name: /^250 g/ }));

    expect(ownPrice().value).toBe('2.00');
    expect(saved()).toMatchObject({ unit_price_target: '8', pack_shop_id: 'smallshop' });
    expect(screen.getByTestId('unit-target-cheaper-pack').textContent).toContain('The 1000 g at Bigshop is 17% cheaper per kilo.');

    fireEvent.click(screen.getByRole('button', { name: 'Use the 1000 g' }));
    expect(ownPrice().value).toBe('8.00');
    expect(screen.queryByTestId('unit-target-cheaper-pack')).toBeNull();
});

test('a percentage goes to the server as typed, which works the target out itself', () => {
    renderOnPage(<Fields alert={alertWith()} />);

    fireEvent.click(screen.getByRole('radio', { name: '% under today’s best' }));
    fireEvent.change(ownPrice(), { target: { value: '12,5' } });
    expect(saved()).toMatchObject({ alert_helper: 'percent', alert_helper_value: '12.5', unit_price_target: '8.75' });
});

test('an amount over the whole price is refused in place, and by the server', () => {
    renderOnPage(<Fields alert={alertWith()} />);

    fireEvent.click(screen.getByRole('radio', { name: '€ under today’s price for my 1000 g' }));
    fireEvent.change(ownPrice(), { target: { value: '10' } });

    expect(screen.getByTestId('unit-target-helper-error').textContent).not.toBe('');
    expect(ownPrice().getAttribute('aria-invalid')).toBe('true');
    expect(saved()).toMatchObject({ alert_helper: 'amount', alert_helper_value: '10' });
});

test('one of the prices is chosen at a time, and the arrow keys go past them', async () => {
    renderOnPage(<Fields alert={alertWith({ target: '7.77' })} />);
    const prices = within(screen.getByRole('radiogroup', { name: 'Alert price' })).getAllByRole('radio');
    const checked = (): string[] => prices.filter((price) => price.getAttribute('aria-checked') === 'true').map((price) => price.textContent);
    expect(checked()).toEqual(['My own price']);

    // The first level: one step further than the last radio.
    prices.at(-1)?.focus();
    fireEvent.keyDown(prices.at(-1)!, { key: 'ArrowDown' });
    expect(document.activeElement).toBe(prices[0]);
    expect(checked()).toEqual([prices[0]?.textContent]);

    // They stop at the own price too: only choosing it goes into the field.
    prices.at(-2)?.focus();
    fireEvent.keyDown(prices.at(-2)!, { key: 'ArrowDown' });
    await new Promise((resolve) => {
        window.requestAnimationFrame(resolve);
    });
    expect(document.activeElement).toBe(prices.at(-1));
    fireEvent.click(prices[0]!);

    // In the field they move the cursor.
    fireEvent.keyDown(ownPrice(), { key: 'ArrowDown' });
    expect(checked()).toEqual([prices[0]?.textContent]);

    // Without a price typed there is nothing to choose yet, so it asks for one.
    fireEvent.click(prices.at(-1)!);
    await waitFor(() => {
        expect(document.activeElement).toBe(ownPrice());
    });
});

test('the space bar on the own price goes into its field', async () => {
    renderOnPage(<Fields alert={alertWith({ target: '7.77' })} />);
    const own = screen.getByRole('radio', { name: 'My own price' });
    own.focus();
    fireEvent.keyDown(own, { key: ' ' });

    await waitFor(() => {
        expect(document.activeElement).toBe(ownPrice());
    });
});

test('removing the alert is said in the same element, and keeps the focus beside it', async () => {
    renderOnPage(<Fields alert={alertWith({ target: '8' })} />);
    const summary = screen.getByTestId('unit-target-summary');
    const remove = screen.getByRole('button', { name: 'Remove alert' });
    remove.focus();
    fireEvent.click(remove);

    expect(screen.getByTestId('unit-target-none')).toBe(summary);
    expect(summary.getAttribute('aria-live')).toBe('polite');
    await waitFor(() => {
        expect(document.activeElement?.contains(summary)).toBe(true);
        expect(document.activeElement).not.toBe(document.body);
    });
});

test('a target the server refuses is tied to the field', () => {
    const alert = alertWith({ target: '8' });

    function Refused(): ReactElement {
        const form = useAlertForm(alert, () => undefined, '');

        return form === null ? <></> : <UnitTarget form={form} errors={{ unit_price_target: 'Too low.' }} />;
    }

    renderOnPage(<Refused />);

    expect(ownPrice().getAttribute('aria-invalid')).toBe('true');
    expect(ownPrice().getAttribute('aria-describedby')?.split(' ').map((id) => document.getElementById(id)?.textContent)).toContain('Too low.');
});

test('a price that cannot be read is not saved as "no alert"', () => {
    renderOnPage(<Fields alert={alertWith({ target: '8' })} />);

    fireEvent.change(ownPrice(), { target: { value: 'cheap' } });

    expect(screen.getByTestId('unit-target-helper-error').textContent).toBe('Enter a price, such as 5.50.');
    expect(saved()).toMatchObject({ unit_price_target: 'cheap' });
});

test('the suggestion is one of the prices, and says why once it is used', () => {
    renderOnPage(<Fields alert={alertWith({ suggestion: suggestionWith() })} />);
    const row = screen.getByTestId('unit-target-suggestion');
    expect(row.textContent).toContain('20% under normal');
    expect(row.textContent).toContain('Pet food often goes about 20% off.');
    expect(screen.queryByTestId('alert-suggestion-detail')).toBeNull();

    fireEvent.click(row);

    expect(row.getAttribute('aria-checked')).toBe('true');
    expect(screen.getByTestId('alert-suggestion-detail').textContent).toBe('The normal price is €10.00 /kg.');
    expect(statusText()).toBe('Alert set to 8. Save changes to keep it.');
    expect(saved()).toMatchObject({ unit_price_target: '8', kept_suggestion: 'sealed-suggestion' });
});

test('the AI is asked once, with no numbers shown until it answers', async () => {
    const asked = answerWith(suggestionWith({ fingerprint: 'f1', unitTarget: '5', depth: 50, insight: 'Products like this often go 50% off.' }));
    const alert = alertWith({ suggestion: suggestionWith({ checking: true, fingerprint: 'f1' }) });
    renderOnPage(<Fields alert={alert} next={{ ...alert }} />);

    expect(screen.getByTestId('unit-target-suggestion-checking').textContent).toContain('Checking how products like this go on sale…');
    expect(screen.queryByText(/under normal/)).toBeNull();

    expect((await screen.findByTestId('unit-target-suggestion')).textContent).toContain('50% under normal');
    expect(statusText()).toBe('Suggested alert updated.');
    expect(asked.mock.calls[0]?.[0]).toBe('/app/products/p1/alert-suggestion');

    // The page as it comes back after a look at another step.
    fireEvent.click(screen.getByRole('button', { name: 'Reload' }));
    expect(screen.getByTestId('unit-target-suggestion').textContent).toContain('50% under normal');
    expect(asked).toHaveBeenCalledOnce();
});

test('the suggestion from the prices stands in when the AI cannot be asked', async () => {
    answerWith({}, 500);
    renderOnPage(<Fields alert={alertWith({ suggestion: suggestionWith({ checking: true, fingerprint: 'f1' }) })} />);

    expect((await screen.findByTestId('unit-target-suggestion')).textContent).toContain('20% under normal');
    expect(screen.queryByTestId('unit-target-suggestion-checking')).toBeNull();
});

test('a suggestion used before the AI answered is still the one that was kept', async () => {
    renderOnPage(<Fields alert={alertWith({ suggestion: suggestionWith() })} next={alertWith({ suggestion: suggestionWith({ unitTarget: '5', sealed: 'other' }) })} />);

    fireEvent.click(screen.getByTestId('unit-target-suggestion'));
    fireEvent.click(screen.getByRole('button', { name: 'Reload' }));

    await waitFor(() => {
        expect(saved()).toMatchObject({ unit_price_target: '8', kept_suggestion: 'sealed-suggestion' });
    });
});

test('a product that moves to another unit loads its target again, and says so', () => {
    const next = alertWith({ unit: 'piece', comparesIn: 'per piece', unitWord: 'piece', state: 'new-state' });
    renderOnPage(<Fields alert={alertWith({ target: '8' })} next={next} />);
    fireEvent.change(ownPrice(), { target: { value: '4' } });

    fireEvent.click(screen.getByRole('button', { name: 'Reload' }));

    // Never €4.00 per kilo read as €4.00 per piece.
    expect(ownPrice().value).toBe('');
    expect(saved()).toMatchObject({ alert_state: 'new-state', unit_price_target: null });
    expect(statusText()).toBe('This product now compares per piece. The target field shows it that way.');
});

describe('without a price per unit', () => {
    const alert = alertWith({ unit: 'pack', comparesIn: 'per pack', packs: [], pinnablePacks: [packOf('Bigshop', 1000, 10, { perPack: 1 }), packOf('Smallshop', 250, 3, { perPack: 1 })] });

    test('the price is for the pack of one shop', () => {
        renderOnPage(<Fields alert={alert} />);

        fireEvent.click(screen.getByRole('radio', { name: /^Smallshop/ }));
        fireEvent.change(screen.getByLabelText('Price for this pack'), { target: { value: '2,50' } });

        expect(screen.getByTestId('pack-target-summary').textContent).toBe('Your alert: €2.50 or less at Smallshop Today: €3.00.');
        expect(saved()).toMatchObject({ unit_price_target: '2.5', pack_shop_id: 'smallshop' });
    });

    test('a size that is refused says why, and the message goes with the next try', () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation((_url, _data, options) => {
            void options?.onError?.({ amount: 'Enter a number.' });
        });
        renderOnPage(<Fields alert={alert} />);

        fireEvent.change(screen.getByLabelText('How much is in this pack?'), { target: { value: 'a box' } });
        fireEvent.keyDown(screen.getByLabelText('How much is in this pack?'), { key: 'Enter' });
        expect(patch.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/shops/bigshop/pack-size', { amount: 'a box', unit: 'g' }]);
        expect(screen.getByText('Enter a number.')).toBeDefined();

        patch.mockImplementation((_url, _data, options) => {
            void options?.onSuccess?.({} as never);
        });
        fireEvent.click(screen.getByRole('button', { name: 'Save size' }));

        expect(screen.queryByText('Enter a number.')).toBeNull();
        expect(statusText()).toBe('Size saved.');
    });
});

test('a size the owner stated can be changed and removed', () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation((_url, _data, options) => {
        void options?.onSuccess?.({} as never);
    });
    renderOnPage(<Fields alert={alertWith({ packs: [packOf('Bigshop', 660, 10, { ownerSize: '660 g', ownerAmount: '660', ownerUnit: 'g', shopSays: '600 g' })] })} />);
    expect(screen.getByTestId('owner-pack-size-line').textContent).toContain('The shop now says 600 g; your size: 660 g.');

    fireEvent.click(screen.getByRole('button', { name: 'Change your size' }));
    expect(screen.getByLabelText<HTMLInputElement>('How much is in this pack?').value).toBe('660');
    fireEvent.click(screen.getByRole('button', { name: 'Save size' }));
    expect(screen.queryByLabelText('How much is in this pack?')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Remove your size' }));
    expect(patch.mock.calls.at(-1)?.[1]).toMatchObject({ amount: '' });
    expect(statusText()).toBe('Your size removed.');
});

test('a size in another unit than the product compares in can still be removed', () => {
    const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
    renderOnPage(<Fields alert={alertWith({ strandedSizes: [{ shopId: 'spar', shop: 'SPAR', size: '100 ml' }] })} />);

    const line = screen.getByTestId('owner-pack-size-stranded');
    expect(line.textContent).toContain('Your size at SPAR, 100 ml, is not in the unit this product compares in.');
    fireEvent.click(screen.getByRole('button', { name: 'Remove your size' }));
    expect(patch.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/shops/spar/pack-size', { amount: '', unit: 'g' }]);
});
