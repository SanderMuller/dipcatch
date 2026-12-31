import { router } from '@inertiajs/react';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { catalogueRow, comparisonWith, errorResult, goneResult, previewResult, suggestionsWith, webRow } from '@/test/addShop';
import { answerWith, renderOnPage } from '@/test/render';
import type { ProbeResult, ShopComparison } from '@/types/add-shop';
import { AddShopPanel } from './AddShopPanel';

const product = { id: 'p1', title: 'Coffee', currency: 'GBP' };
const suggestions = suggestionsWith({ catalogue: [catalogueRow('Spar')] });
const start = { url: 'https://start.example/p' };

function checkPage(url = 'https://shop.example/p'): void {
    fireEvent.change(screen.getByLabelText('Add another shop'), { target: { value: url } });
    fireEvent.click(screen.getByRole('button', { name: 'Check price' }));
}

/** The server's answer to a form, without the page around it. */
function answerForm(errors: Record<string, string> = {}): MockInstance<typeof router.post> {
    return vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onStart?.({} as never);

        if (Object.keys(errors).length === 0) {
            void options?.onSuccess?.({} as never);
        } else {
            void options?.onError?.(errors);
        }

        options?.onFinish?.({} as never);
    });
}

test('reads the page, hides the list and the form meanwhile, and can be stopped', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Promise(() => undefined)));
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);
    expect(screen.getByRole('button', { name: 'Add Spar' })).toBeDefined();

    checkPage();

    expect(screen.getByTestId('add-shop-checking').textContent).toContain('Checking the price on the shop’s page.');
    expect(screen.getByTestId('add-shop-status').textContent).toContain('Checking the price on the shop’s page.');
    expect(screen.queryByLabelText('Add another shop')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Add Spar' })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

    // The address stays, to correct it.
    expect(screen.getByLabelText<HTMLInputElement>('Add another shop').value).toBe('https://shop.example/p');
    await waitFor(() => {
        expect(document.activeElement).toBe(screen.getByLabelText('Add another shop'));
    });
});

test('says what the check found, in the element that was there before it', async () => {
    answerWith(previewResult({ price: '€5.00', comparison: comparisonWith({ doubtsSameProduct: true }) }));
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);
    const status = screen.getByTestId('add-shop-status');

    checkPage();

    await waitFor(() => {
        expect(status.textContent).toContain('Price found at Example: €5.00. This may be a different product.');
    });
});

test('confirming sends the draft only, empties the form and gives the list back', async () => {
    answerWith(previewResult());
    const post = answerForm();
    const onAdded = vi.fn();
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} onAdded={onAdded} />);

    checkPage();
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm: same product' }));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/shops', { draft: 'draft-1' }]);
    expect(onAdded).toHaveBeenCalledOnce();
    expect(screen.getByLabelText<HTMLInputElement>('Add another shop').value).toBe('');
    expect(screen.getByRole('button', { name: 'Add Spar' })).toBeDefined();
    expect(screen.getAllByRole('status').map((status) => status.textContent)).toContain('Example was added.');
});

test('"Different product" saves nothing', async () => {
    answerWith(previewResult());
    const post = answerForm();
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);

    checkPage();
    fireEvent.click(await screen.findByRole('button', { name: 'Different product' }));

    expect(screen.getByLabelText<HTMLInputElement>('Add another shop').value).toBe('');
    expect(post).not.toHaveBeenCalled();
});

test('a preview that is no longer good is checked again; at the shop limit it stays', async () => {
    const asked = answerWith(previewResult());
    answerForm({ limit: 'Full.' });
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);

    checkPage();
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm: same product' }));
    expect(screen.getByRole('button', { name: 'Confirm: same product' })).toBeDefined();
    expect(asked).toHaveBeenCalledOnce();

    answerForm({ draft: 'Check again.' });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm: same product' }));
    await waitFor(() => {
        expect(asked).toHaveBeenCalledTimes(2);
    });
});

test('checks a suggestion picked elsewhere on the page, once per pick', async () => {
    const asked = answerWith(errorResult('No.'));
    const { unmount } = renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={{ url: 'https://start.example/p', findingId: 7 }} />);

    await screen.findByText('No.');
    expect(JSON.parse(asked.mock.calls[0]?.[1]?.body as string)).toEqual({ url: 'https://start.example/p', finding_id: 7, product_id: 'p1' });
    expect(asked).toHaveBeenCalledOnce();
    unmount();
});

test('checks a web suggestion of the list as that suggestion', async () => {
    const asked = answerWith(previewResult());
    renderOnPage(<AddShopPanel product={product} suggestions={suggestionsWith({ web: [webRow(7, 'Beans')] })} />);

    fireEvent.click(screen.getByRole('button', { name: 'Add Beans' }));

    await screen.findByTestId('preview-compare');
    expect(JSON.parse(asked.mock.calls[0]?.[1]?.body as string)).toEqual({ url: 'https://beans.example/p/1', finding_id: 7, product_id: 'p1' });
});

test('a page that cannot be read says why, next to the form, and can be kept as a link', async () => {
    answerWith(errorResult('This shop is blocking automated checks.', 'link-1'));
    const post = answerForm();
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);

    checkPage();
    const alert = await screen.findByRole('alert');
    expect(alert.textContent).toContain('This shop is blocking automated checks.');
    expect(screen.getByLabelText('Add another shop')).toBeDefined();

    const keep = within(alert).getByRole('button', { name: 'Keep as a link' });
    keep.focus();
    fireEvent.click(keep);
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/shops/link', { token: 'link-1' }]);
    expect(screen.getByTestId('add-shop-status').textContent).toBe('The page was kept as a link.');
    await waitFor(() => {
        expect(document.activeElement).toBe(screen.getByLabelText('Add another shop'));
    });
});

test('trying a different URL empties the address and puts focus there', async () => {
    answerWith(errorResult('No.'));
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);

    checkPage();
    const again = await screen.findByRole('button', { name: 'Try a different URL' });
    again.focus();
    fireEvent.click(again);

    const address = screen.getByLabelText<HTMLInputElement>('Add another shop');
    expect(address.value).toBe('');
    expect(document.activeElement).toBe(address);
    expect(screen.queryByRole('alert')).toBeNull();
});

test('offers no link where keeping the page makes no sense', async () => {
    answerWith(errorResult('Too fast.'));
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={start} />);

    await screen.findByText('Too fast.');
    expect(screen.queryByRole('button', { name: 'Keep as a link' })).toBeNull();
});

async function openPreview(result: ProbeResult): Promise<void> {
    answerWith(result);
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={start} />);
    await screen.findByTestId('preview-compare');
}

test('shows the page beside the product, with the words that differ marked', async () => {
    await openPreview(previewResult({ unitPrice: '€10.00 /kg', regularUnitPrice: '€12.00 /kg', regularPrice: '€6.00', packLine: '€5.00 for 500 g' }));

    expect(screen.getAllByTestId('title-diff-word').map((word) => word.textContent)).toEqual(['dark']);
    expect(screen.getByTestId('preview-price').textContent).toBe('€10.00 /kg€12.00 /kg');
    expect(screen.getByTestId('preview-pack').textContent).toBe('€5.00 for 500 g€6.00');
    expect(screen.getByTestId('preview-open-page').getAttribute('href')).toBe('https://example.example/p/1');
    expect(screen.getByTestId('preview-tracked').textContent).toContain('Beanstore · 500 g');
});

test.each<[string, Partial<ShopComparison>, string, string[]]>([
    ['nothing to say', {}, 'none', ['preview-signals', 'other-pack-note', 'same-product-warning']],
    ['a doubt', { doubtsSameProduct: true }, 'same-product-warning', ['preview-signals']],
    ['another pack', { otherPack: 'This page sells 300 g.' }, 'other-pack-note', ['same-product-warning']],
    ['a shared barcode', { barcodeShop: 'Beanstore' }, 'signal-barcode', ['signal-ai', 'signal-pack']],
    ['the same pack', { samePack: true }, 'signal-pack', ['signal-barcode']],
    ['a match', { matchPercent: 93 }, 'signal-ai', ['same-product-warning']],
])('the preview with %s', async (_name, comparison, shown, hidden) => {
    await openPreview(previewResult({ comparison: comparisonWith(comparison) }));

    if (shown !== 'none') {
        expect(screen.getByTestId(shown)).toBeDefined();
    }

    for (const test of hidden) {
        expect(screen.queryByTestId(test)).toBeNull();
    }
});

test('asks for selectors in the currency of the product, and offers to request the shop', async () => {
    answerWith({ state: 'manual_selector', message: 'No element on the page matches that selector.' });
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={start} />);

    const price = await screen.findByLabelText('Price selector');
    expect(price.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById('price-selector-error')?.textContent).toContain('No element on the page matches');
    expect(screen.getByRole('link', { name: 'Request a shop' }).getAttribute('href')).toBe('/app/support?type=shop_request&shop_url=https%3A%2F%2Fstart.example%2Fp');

    const asked = answerWith(previewResult());
    fireEvent.change(price, { target: { value: '.cost' } });
    fireEvent.click(screen.getByRole('button', { name: 'Try selector' }));
    await screen.findByTestId('preview-compare');
    expect(JSON.parse(asked.mock.calls[0]?.[1]?.body as string)).toMatchObject({ currency: 'GBP', selectors: { price: '.cost' } });
});

test('asks which variant to track', async () => {
    answerWith({ state: 'variant_chooser', chosen: 'a', variants: [{ key: 'a', label: '3 kg', description: '€5 · a' }, { key: 'b', label: '10 kg', description: '€9 · b' }] });
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={start} />);

    const variants = await screen.findByRole('radiogroup', { name: 'Pick the one to track' });
    expect(screen.getByTestId('add-shop-status').textContent).toContain('Multiple variants on this page.');
    fireEvent.click(within(variants).getByText('10 kg'));
    const asked = answerWith(previewResult());
    fireEvent.click(screen.getByRole('button', { name: 'Use this variant' }));

    await screen.findByTestId('preview-compare');
    expect(JSON.parse(asked.mock.calls[0]?.[1]?.body as string)).toMatchObject({ variant_key: 'b' });
});

test('lists the shops of a pasted Klarna page, and says when they are looked up', async () => {
    const result = errorResult('This is a comparison site, not a shop.');

    if (result.state === 'error') {
        answerWith({ ...result, error: { ...result.error, leads: [{ shop: 'Beans', price: '€5.00', title: 'Coffee' }], lookingUpLeads: true } });
    }

    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} start={start} />);

    expect((await screen.findByTestId('klarna-leads')).textContent).toContain('Beans€5.00Coffee');
    expect(screen.getByTestId('klarna-leads-looking-up')).toBeDefined();
});

test('all photos of the page open large, and one that fails gives way to the tile', async () => {
    await openPreview(previewResult({ images: ['https://img.example/1.jpg', 'https://img.example/2.jpg'] }));
    expect(screen.getByTestId('preview-photo-count').textContent).toBe('2 photos');
    expect(screen.getByTestId('preview-image').getAttribute('referrerpolicy')).toBe('no-referrer');

    fireEvent.click(screen.getByTestId('preview-photo'));
    const dialog = await screen.findByRole('dialog', { name: 'Photos on Example' });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Photo 2' }));
    expect(screen.getByTestId('preview-photo-large').getAttribute('src')).toBe('https://img.example/2.jpg');

    fireEvent.error(screen.getByTestId('preview-image'));
    expect(screen.queryByTestId('preview-image')).toBeNull();
});

test('a shop that is being added cannot be cancelled any more', async () => {
    answerWith(previewResult());
    vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onStart?.({} as never);
    });
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);
    checkPage();
    fireEvent.click(await screen.findByRole('button', { name: 'Confirm: same product' }));

    fireEvent.click(screen.getByRole('button', { name: 'Different product' }));

    expect(screen.queryByLabelText('Add another shop')).toBeNull();
});

test('the list of suggestions loads again when the page of one is gone', async () => {
    answerWith(goneResult());
    const reload = vi.spyOn(router, 'reload').mockImplementation(() => undefined);
    renderOnPage(<AddShopPanel product={product} suggestions={suggestions} />);

    fireEvent.click(screen.getByRole('button', { name: 'Add Spar' }));

    expect((await screen.findByRole('alert')).textContent).toContain('The shop no longer has this page.');
    expect(reload).toHaveBeenCalledOnce();
    expect(reload.mock.calls[0]?.[0]).toMatchObject({ only: ['shopSuggestions'] });
});
