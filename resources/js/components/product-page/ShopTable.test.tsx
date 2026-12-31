import { fireEvent, screen, within } from '@testing-library/react';
import { vi } from 'vitest';
import { perUnitRow, shopRow, shopsWith } from '@/test/productPage';
import { renderOnPage } from '@/test/render';
import type { ShopComparison, ShopRow } from '@/types/product-page';
import { ShopTable } from './ShopTable';

const onEdit = vi.fn();
const onAskSize = vi.fn();
const onRemove = vi.fn();

const show = (rows: ShopRow[], change: Partial<ShopComparison> = {}): HTMLElement[] => {
    renderOnPage(<ShopTable shops={shopsWith(rows, change)} onEdit={onEdit} onAskSize={onAskSize} onRemove={onRemove} />);

    return screen.queryAllByTestId('shop-row');
};

const priceCell = (row: HTMLElement | undefined): string => within(row ?? document.body).getByTestId('shop-price-cell').textContent;

test('marks a shop with notes, outside the link to the shop', () => {
    const rows = show([shopRow('Noted', { notes: 'Ships only to NL' }), shopRow('Blank', { notes: '' }), shopRow('None')]);
    const notes = screen.getAllByRole('img', { name: 'Your notes' });

    expect(notes).toHaveLength(1);
    expect(rows[0]?.contains(notes[0] ?? null)).toBe(true);
    expect(notes[0]?.closest('a')).toBeNull();
});

test('a price per unit leads, with the pack price under it and one best value', () => {
    const rows = show([perUnitRow('Big', { isBestValue: true }), perUnitRow('Small')], { priceLabel: 'Price per kilo' });

    expect(screen.getByRole('columnheader', { name: 'Price per kilo' })).toBeDefined();
    expect(priceCell(rows[0])).toMatch(/^€10\.00 \/kg.*Best value.*€5\.00/);
    expect(screen.getAllByTestId('best-value-chip')).toHaveLength(1);
    expect(rows[0]?.contains(screen.getByTestId('best-value-chip'))).toBe(true);
});

test('a size borrowed from the other shops is marked as an estimate', () => {
    show([perUnitRow('Counts', { unitPrice: { kind: 'figure', text: '€10.00 /kg', badge: { label: 'estimated', hint: 'This page gives the pack as 12 pieces.', test: 'pack-converted' } } })]);

    expect(screen.getByTestId('pack-converted').textContent).toContain('estimated');
});

test('an unknown pack size reads as such and asks the owner for it', () => {
    const row = shopRow('Beanstore', { packSize: null, asksPackSize: true });
    const [shown] = show([row]);

    expect(within(shown ?? document.body).getByTestId('shop-pack-size').textContent).toBe('–Unknown');
    expect(priceCell(shown)).toContain('Pack size unknown');
    fireEvent.click(screen.getByRole('button', { name: 'Add the size for Beanstore' }));
    expect(onAskSize).toHaveBeenCalledWith(row);
});

test('a shop kept as a link has no price', () => {
    const [row] = show([shopRow('Walled', { price: null, unitPrice: { kind: 'note', text: 'DipCatch cannot read this shop.', badge: null } })]);

    expect(priceCell(row)).toMatch(/^Link only.*DipCatch cannot read this shop\./);
});

test('says the stock in words beside its icon', () => {
    const rows = show([shopRow('In'), shopRow('Out', { stock: 'out', stockText: 'Out of stock' }), shopRow('Unknown', { stock: 'unknown', stockText: 'Stock unknown' })]);

    expect(rows.map((row) => within(row).getByTestId('shop-stock-cell').textContent)).toEqual(['In stock', 'Out of stock', 'Stock unknown']);
});

test('prints a price for members under the price for everyone', () => {
    const [row] = show([shopRow('Beanstore', { conditional: 'Bonus card · €1.49' })]);

    expect(priceCell(row)).toMatch(/€5\.00.*Bonus card · €1\.49/);
});

test('the menu of a row edits, removes, reports and finds the other products of that shop', async () => {
    const row = shopRow('Beanstore');
    show([row]);
    const open = async (): Promise<HTMLElement> => {
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Beanstore' }));

        return screen.findByRole('menu');
    };

    const menu = await open();
    expect(within(menu).getByRole('menuitem', { name: 'Open' }).getAttribute('href')).toBe('https://beanstore.example/p/1');
    expect(within(menu).getByRole('menuitem', { name: 'Your products at this shop' }).getAttribute('href')).toBe('/app/products?shop=beanstore.example');
    expect(within(menu).getByRole('menuitem', { name: 'Report a problem' }).getAttribute('href')).toBe(row.reportUrl);
    fireEvent.click(within(menu).getByRole('menuitem', { name: 'Edit shop' }));
    expect(onEdit).toHaveBeenCalledWith(row);

    fireEvent.click(within(await open()).getByRole('menuitem', { name: 'Remove' }));
    expect(onRemove).toHaveBeenCalledWith(row);
});

test('a product without shops says how to start', () => {
    show([]);

    expect(screen.getByText('No shops yet. Add one to start following a price.')).toBeDefined();
});
