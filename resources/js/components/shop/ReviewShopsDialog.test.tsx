import { router } from '@inertiajs/react';
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { useState } from 'react';
import type { ReactElement } from 'react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { errorResult, goneResult, previewResult, reviewItem, reviewProduct } from '@/test/addShop';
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
        expect((screen.getByTestId(test) as HTMLButtonElement).disabled).toBe(false);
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
    expect(done.textContent).toContain('You added 1 shop. 1 suggestion is hidden for its product. 1 skipped suggestion stays on the dashboard.');
    expect(post).toHaveBeenCalledTimes(2);

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));
    expect(onChanged).toHaveBeenCalledOnce();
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

test('the focus stays in the dialog when the page turns out to be gone', async () => {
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
    const skipButton = await screen.findByTestId('review-skip');
    skipButton.focus();

    answerPage();
    await screen.findByTestId('review-page-gone');

    expect(screen.getByRole('dialog').contains(document.activeElement)).toBe(true);
});
