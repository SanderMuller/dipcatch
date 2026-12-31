import { router } from '@inertiajs/react';
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { comparisonWith, errorResult, goneResult, previewResult, reviewItem, reviewProduct } from '@/test/addShop';
import { renderOnPage } from '@/test/render';
import type { ProbeResult, ReviewItem } from '@/types/add-shop';
import { ReviewShopsDialog } from './ReviewShopsDialog';

const cheese = reviewItem('cheese', 'Spar');
const beans = reviewItem('cheese', 'Beans', { findingId: 7, chain: null, externalId: null });
const coffee = reviewItem('coffee', 'Jumbo');

function serve(items: ReviewItem[], page: ProbeResult = previewResult(), gone: string[] = []): ReturnType<typeof vi.fn<typeof fetch>> {
    const answer = vi.fn<typeof fetch>(async (input) => {
        const url = input as string;
        const product = /shop-review\/(\w+)/.exec(url)?.[1];

        if (product !== undefined) {
            return Promise.resolve(gone.includes(product) ? new Response('', { status: 404 }) : new Response(JSON.stringify(reviewProduct(product))));
        }

        return Promise.resolve(new Response(JSON.stringify(url.includes('shop-probe') ? page : { items })));
    });
    vi.stubGlobal('fetch', answer);

    return answer;
}

function answerForms(): MockInstance<typeof router.post> {
    return vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        void options?.onSuccess?.({} as never);
    });
}

function Page({ onChanged }: { onChanged: () => void }): ReactElement {
    const [open, setOpen] = useState(true);
    const [chosen] = useState({ productId: 'cheese', host: 'spar.example' });

    return (
        <ReviewShopsDialog
            chosen={open ? chosen : null}
            onClose={() => {
                setOpen(false);
            }}
            onChanged={onChanged}
        />
    );
}

function open(): ReturnType<typeof vi.fn<() => void>> {
    const onChanged = vi.fn<() => void>();
    renderOnPage(<Page onChanged={onChanged} />);

    return onChanged;
}

const position = async (text: string): Promise<void> => {
    await waitFor(() => {
        expect(screen.getByTestId('review-position').textContent).toBe(text);
    });
};

async function press(test: string): Promise<void> {
    await waitFor(() => {
        expect(screen.getByTestId(test).getAttribute('aria-disabled')).not.toBe('true');
    });
    fireEvent.click(screen.getByTestId(test));
}

test('walks the suggestions, sums up at the end, and tells the dashboard that something changed', async () => {
    serve([cheese, beans, coffee]);
    const post = answerForms();
    const onChanged = open();

    await position('Suggestion 1 of 3');
    expect(screen.getByRole('dialog', { name: 'Is Spar selling the same product?' })).toBeDefined();
    expect((await screen.findByTestId('review-product-title')).textContent).toBe('Coffee');
    await press('review-add');
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/cheese/shops', { draft: 'draft-1' }]);
    // The dashboard behind the dialog does not load on each step.
    expect(post.mock.calls[0]?.[2]).toMatchObject({ only: ['errors'] });

    await position('Suggestion 2 of 3');
    await press('review-decline');
    expect(post.mock.calls[1]?.[0]).toBe('/app/products/cheese/findings/7/dismiss');

    await position('Suggestion 3 of 3');
    await press('review-skip');

    const done = await screen.findByTestId('review-done');
    const summary = 'You added 1 shop. 1 suggestion is hidden for its product. 1 skipped suggestion stays on the dashboard.';
    expect(done.textContent).toContain(summary);
    expect(screen.getByTestId('review-ending').textContent).toBe(`All suggestions reviewed. ${summary}`);
    expect(post).toHaveBeenCalledTimes(2);

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(onChanged).toHaveBeenCalledOnce();
});

test('checks a web suggestion as that suggestion', async () => {
    const asked = serve([beans]);
    open();
    await screen.findByTestId('review-page-price');

    const probe = asked.mock.calls.find(([url]) => (url as string).includes('shop-probe'));
    expect(JSON.parse(probe?.[1]?.body as string)).toEqual({ url: beans.url, finding_id: 7, product_id: 'cheese' });
});

test('shows the price of the page, and every reason to doubt it', async () => {
    serve([cheese], previewResult({ price: '€3.29', unitPrice: '€6.58 /kg', comparison: comparisonWith({ doubtsSameProduct: true, otherPack: 'This page sells 300 g.', alreadyTracked: 'You already track this page.' }) }));
    open();

    expect((await screen.findByTestId('review-page-price')).textContent).toBe('€3.29 · €6.58 /kg');
    const shop = within(screen.getByTestId('review-shop'));
    expect(shop.getByTestId('same-product-warning').textContent).toContain('This may be a different product');
    expect(shop.getByTestId('other-pack-note').textContent).toBe('This page sells 300 g.');
    expect(shop.getByText('You already track this page.')).toBeDefined();
});

test('goes on when the suggestion to hide was gone already', async () => {
    serve([cheese, coffee]);
    vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        expect(options?.onHttpException?.({ status: 404 } as never)).toBe(false);
    });
    open();
    await screen.findByTestId('review-decline');
    await press('review-decline');

    await position('Suggestion 2 of 2');
});

test('closing after skips only leaves the dashboard as it is', async () => {
    serve([cheese]);
    const onChanged = open();

    await skip();
    fireEvent.click(await screen.findByRole('button', { name: 'Done' }));

    expect(onChanged).not.toHaveBeenCalled();
});

async function skip(): Promise<void> {
    await screen.findByTestId('review-skip');
    await press('review-skip');
}

test('a dataset suggestion is hidden by its row', async () => {
    serve([cheese]);
    const post = answerForms();
    open();

    await screen.findByTestId('review-decline');
    await press('review-decline');

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/cheese/suggestions/dismiss', { chain: 'spar', external_id: '1' }]);
});

test('passes over a product that was paused while the dialog was open', async () => {
    serve([cheese, coffee, beans], previewResult(), ['coffee']);
    open();

    await skip();

    await position('Suggestion 3 of 3');
    expect(await screen.findByRole('dialog', { name: 'Is Beans selling the same product?' })).toBeDefined();
});

test('says so when the suggestion is no longer there', async () => {
    serve([]);
    open();

    expect((await screen.findByTestId('review-gone')).textContent).toContain('This suggestion is no longer there');
});

test('a page that cannot be read offers no add, only a link to keep', async () => {
    serve([cheese], errorResult('Blocked.', 'link-1'));
    const post = answerForms();
    open();

    expect((await screen.findByTestId('review-page-error')).textContent).toContain('Blocked.');
    expect(screen.queryByTestId('review-add')).toBeNull();
    expect(screen.getByTestId('review-decline')).toBeDefined();
    await press('review-keep-link');

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/cheese/shops/link', { token: 'link-1' }]);
    expect((await screen.findByTestId('review-done')).textContent).toContain('You added 1 shop.');
});

test('tells the dashboard about a shop whose answer comes after the dialog was closed', async () => {
    serve([cheese]);
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onStart?.({} as never);
    });
    const onChanged = open();
    await screen.findByTestId('review-add');
    await press('review-add');

    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    expect(onChanged).not.toHaveBeenCalled();

    act(() => {
        void post.mock.calls[0]?.[2]?.onSuccess?.({} as never);
    });
    expect(onChanged).toHaveBeenCalledOnce();
});

test('a product that does not load can be asked for again', async () => {
    let fails = true;
    const answer = serve([cheese]);
    const answers = answer.getMockImplementation();
    answer.mockImplementation(async (input, init) => fails && /shop-review\/\w/.test(input as string)
        ? Promise.resolve(new Response('', { status: 500 }))
        : (answers as typeof fetch)(input, init));
    open();

    const failed = await screen.findByTestId('review-product-failed');
    fails = false;
    fireEvent.click(within(failed).getByRole('button', { name: 'Try again' }));

    expect(await screen.findByTestId('review-product-title')).toBeDefined();
});

test('a price filled in by hand starts in the currency of the product', async () => {
    const answer = serve([cheese], { state: 'manual_selector', message: null });
    const answers = answer.getMockImplementation();
    answer.mockImplementation(async (input, init) => /shop-review\/\w/.test(input as string)
        ? Promise.resolve(new Response(JSON.stringify({ ...reviewProduct('cheese'), currency: 'GBP' })))
        : (answers as typeof fetch)(input, init));
    open();

    expect(await screen.findByRole('button', { name: 'Currency GBP' })).toBeDefined();
});

test('a page that is gone takes its suggestion away, and offers the next one only', async () => {
    serve([cheese, coffee], goneResult());
    const post = answerForms();
    const onChanged = open();

    expect((await screen.findByTestId('review-page-gone')).textContent).toBe('This shop no longer sells this productIts page is gone, so we removed this suggestion.');
    expect(screen.getByTestId('review-status').textContent).toBe('This shop no longer sells this product. Its page is gone, so we removed this suggestion.');

    for (const test of ['review-page-error', 'review-keep-link', 'review-add', 'review-skip', 'review-decline']) {
        expect(screen.queryByTestId(test)).toBeNull();
    }

    await press('review-next');
    await position('Suggestion 2 of 2');
    await press('review-next');

    expect((await screen.findByTestId('review-done')).textContent).toContain('You added no shops. 2 suggestions were removed, because the shops no longer sell the products.');
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(onChanged).toHaveBeenCalledOnce();
});

test('the dashboard loads again when the dialog closes on a page that is gone', async () => {
    serve([cheese, coffee], goneResult());
    const onChanged = open();

    await screen.findByTestId('review-page-gone');
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });

    expect(onChanged).toHaveBeenCalledOnce();
});

test.each(['review-skip', 'review-decline'])('the focus stays in the dialog when the page turns out to be gone, from %s', async (button) => {
    let answerPage = (): void => undefined;
    const answer = serve([cheese], goneResult());
    const answers = answer.getMockImplementation() as typeof fetch;
    answer.mockImplementation(async (input, init) => {
        if ((input as string).includes('shop-probe')) {
            await new Promise<void>((resolve) => {
                answerPage = resolve;
            });
        }

        return answers(input, init);
    });
    open();
    (await screen.findByTestId(button)).focus();

    answerPage();
    await screen.findByTestId('review-page-gone');

    expect(screen.getByRole('dialog').contains(document.activeElement)).toBe(true);
});

test('a page found gone while the suggestion is being hidden counts once', async () => {
    let answerPage = (): void => undefined;
    const answer = serve([cheese, coffee], goneResult());
    const answers = answer.getMockImplementation() as typeof fetch;
    answer.mockImplementation(async (input, init) => {
        if ((input as string).includes('shop-probe')) {
            await new Promise<void>((resolve) => {
                answerPage = resolve;
            });
        }

        return answers(input, init);
    });
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onStart?.({} as never);
    });
    const onChanged = open();
    await screen.findByTestId('review-decline');
    await press('review-decline');

    answerPage();
    await screen.findByTestId('review-page-gone');
    act(() => {
        void post.mock.calls[0]?.[2]?.onSuccess?.({} as never);
        // A second end of the same step takes no other suggestion away.
        void post.mock.calls[0]?.[2]?.onSuccess?.({} as never);
    });

    await position('Suggestion 2 of 2');
    await press('review-skip');
    expect((await screen.findByTestId('review-done')).textContent).toContain('You added no shops. 1 suggestion was removed, because the shop no longer sells the product. 1 skipped suggestion stays on the dashboard.');

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(onChanged).toHaveBeenCalledOnce();
});

test.each<[string, ProbeResult, string]>([
    ['a price', previewResult(), 'Price found at Example'],
    ['variants', { state: 'variant_chooser', chosen: null, variants: [{ key: 'a', label: '3 kg', description: '' }] }, 'Multiple variants on this page.'],
    ['no price', { state: 'manual_selector', message: null }, 'We couldn’t find the price on that page.'],
])('says that it reads the page, and what it found: %s', async (_name, page, found) => {
    let answerPage = (): void => undefined;
    const answer = serve([cheese], page);
    const answers = answer.getMockImplementation() as typeof fetch;
    answer.mockImplementation(async (input, init) => {
        if ((input as string).includes('shop-probe')) {
            await new Promise<void>((resolve) => {
                answerPage = resolve;
            });
        }

        return answers(input, init);
    });
    open();

    const status = await screen.findByTestId('review-status');
    await waitFor(() => {
        expect(status.textContent).toBe('Reading the product page on Spar. This takes a few seconds.');
    });

    answerPage();
    await waitFor(() => {
        expect(status.textContent).toContain(found);
    });
});

test('the focus goes to the question when the button that had it is gone', async () => {
    let fails = true;
    const answer = serve([cheese]);
    const answers = answer.getMockImplementation() as typeof fetch;
    answer.mockImplementation(async (input, init) => fails && /shop-review\/\w/.test(input as string)
        ? Promise.resolve(new Response('', { status: 500 }))
        : answers(input, init));
    open();
    const again = within(await screen.findByTestId('review-product-failed')).getByRole('button', { name: 'Try again' });
    again.focus();

    fails = false;
    fireEvent.click(again);
    await screen.findByTestId('review-product-title');

    expect(document.activeElement?.contains(screen.getByTestId('review-position'))).toBe(true);
    expect(document.activeElement).not.toBe(document.body);
});
