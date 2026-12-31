import { router } from '@inertiajs/react';
import { act, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, pageWith, renderOnPage } from '@/test/render';
import type { SuggestedProduct, SuggestedShop, SuggestedShopsData } from '@/types/dashboard';
import { SuggestedShops } from './SuggestedShops';

const spar: SuggestedShop = {
    shop: { host: 'spar.nl', name: 'SPAR', favicon: '/spar.png', href: 'https://spar.nl/p/beemster', rel: 'noopener noreferrer' },
    title: 'Beemster cheese slices',
    price: '€24.60 /kg · €3.69',
    priceSource: 'Regular price from the daily dataset',
    lead: '',
    match: { label: '95% match', tone: 'sure' },
    words: [{ text: 'Beemster', differs: false }, { text: 'slices', differs: true }],
    productWords: [{ text: 'Beemster', differs: false }],
};

const cheese: SuggestedProduct = { id: 'cheese', title: 'Beemster', image: null, now: 'Now €3.49 at Albert Heijn', trackedAt: ['Albert Heijn · 150 g'], shops: [spar] };

const data: SuggestedShopsData = { aiChecked: true, products: [cheese], offersPro: true, aiPrompt: null };

const show = (changes: Partial<SuggestedShopsData> = {}, shared = {}): ReturnType<typeof renderOnPage> => renderOnPage(<SuggestedShops suggested={{ ...data, ...changes }} />, shared);

test('a shop has its price, how sure the match is, and a link to its page', () => {
    show();
    const row = within(screen.getByTestId('suggested-shop'));
    const link = row.getByRole('link', { name: 'Open SPAR in a new tab to check the product' });

    expect(row.getByTestId('suggested-shop-price').textContent).toBe('€24.60 /kg · €3.69. Regular price from the daily dataset');
    expect(row.getByText('95% match')).toBeDefined();
    expect([link.getAttribute('href'), link.getAttribute('target'), link.getAttribute('rel')]).toEqual(['https://spar.nl/p/beemster', '_blank', 'noopener noreferrer']);
    expect(row.queryByTestId('suggested-shop-lead')).toBeNull();
});

test('a lead in another size names the size and the source', () => {
    show({ products: [{ ...cheese, shops: [{ ...spar, match: null, lead: 'Other size: 7 kg · Found through Klarna' }] }] });

    expect(screen.getByTestId('suggested-shop-lead').textContent).toBe('Other size: 7 kg · Found through Klarna');
    expect(screen.queryByText(/match$/)).toBeNull();
});

test('reviewing asks for this product and starts at this shop', async () => {
    const fetch = answerWith({ items: [] });
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Review SPAR for Beemster' }));

    await vi.waitFor(() => {
        expect(fetch.mock.calls.map((call) => call[0])).toContain('/app/shop-review?product=cheese&host=spar.nl');
    });
});

test('comparing marks the words the names do not share', async () => {
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Compare SPAR with Beemster' }));
    const dialog = within(await screen.findByRole('dialog'));

    expect(dialog.getByText('Is this the same product?')).toBeDefined();
    expect(dialog.getAllByTestId('title-diff-word').map((word) => word.textContent)).toEqual(['slices']);
    expect(dialog.getByText('Albert Heijn · 150 g')).toBeDefined();
    expect(dialog.getByRole('link', { name: 'Open the page' }).getAttribute('href')).toBe('https://spar.nl/p/beemster');
});

test('it asks before it stops suggesting a shop', async () => {
    const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
    show();

    await userEvent.click(screen.getByRole('button', { name: 'Options for SPAR' }));
    await userEvent.click(await screen.findByRole('menuitem', { name: 'Don’t suggest SPAR' }));
    expect((await screen.findByRole('dialog')).textContent).toContain('Stop suggesting SPAR?');
    expect(post).not.toHaveBeenCalled();

    await userEvent.click(screen.getByTestId('hide-shop-confirm-button'));
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/hidden-shops', { host: 'spar.nl' }]);
    expect(post.mock.calls[0]?.[2]).toMatchObject({ only: ['suggestedShops'] });
});

test('nothing to suggest points a free account at Pro, and a Pro account at nothing', () => {
    const { unmount } = show({ products: [] }, { proPitch: { canBuy: true, buttonLabel: 'Try Pro' } });
    expect(screen.getByText('No suggested shops right now.')).toBeDefined();
    expect(screen.getByTestId('suggestions-pro-hint')).toBeDefined();
    unmount();

    show({ products: [] }, { proPitch: null });
    expect(screen.getByText('No suggested shops right now.')).toBeDefined();
    expect(screen.queryByTestId('suggestions-pro-hint')).toBeNull();
});

test('the list stays while it is read again', () => {
    const { result, Page } = pageWith<SuggestedShopsData | undefined>(undefined, (shown) => <SuggestedShops suggested={shown} />);
    renderOnPage(<Page />);
    expect(screen.getByText('Looking for other shops that sell your products…')).toBeDefined();

    act(() => {
        result.answer(data);
    });
    act(() => {
        result.answer(undefined);
    });

    expect(screen.getByTestId('suggested-shop')).toBeDefined();
});
