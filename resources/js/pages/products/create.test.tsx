import { router } from '@inertiajs/react';
import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { vi } from 'vitest';
import type { MockInstance } from 'vitest';
import { errorResult, previewResult, shopNamed, suggestionsWith } from '@/test/addShop';
import { alertWith, suggestionWith } from '@/test/alert';
import { renderOnPage } from '@/test/render';
import type { ShopPreview } from '@/types/add-shop';
import type { NameSearchAnswer, NameSearchRow, WebSearchAnswer, WizardProps } from '@/types/wizard';
import CreateProduct from './create';

const product = { id: 'p1', title: 'Coffee', imageUrl: '', currency: 'EUR' };

function openWizard(change: Partial<WizardProps> = {}): void {
    renderOnPage(<CreateProduct mode="url" step={1} product={null} {...change} />, {}, '/app/products/create');
}

/** Answers each address in turn; the last answer stays. */
function answer(answers: Record<string, unknown[]>): ReturnType<typeof vi.fn<typeof fetch>> {
    const left = Object.fromEntries(Object.entries(answers).map(([path, bodies]) => [path, [...bodies]]));
    const mock = vi.fn<typeof fetch>(async (path) => {
        const bodies = left[path as string] ?? [];
        const body = bodies.length > 1 ? bodies.shift() : bodies[0];

        return Promise.resolve(body instanceof Response ? body : new Response(JSON.stringify(body)));
    });
    vi.stubGlobal('fetch', mock);

    return mock;
}

function row(title: string, change: Partial<NameSearchRow> = {}): NameSearchRow {
    return { title, url: `https://shop.example/${title}`, shop: shopNamed('Shop'), packSize: null, price: null, snippet: null, photo: null, fetchedPhoto: null, ...change };
}

function found(rows: NameSearchRow[], web: Partial<{ offered: boolean; block: string | null }> = {}, bolFailed = false): NameSearchAnswer {
    return { link: null, text: 'peanut butter', rows, bolFailed, announcement: `${rows.length} products found.`, web: { offered: true, block: null, ticket: 'ticket-1', ...web } };
}

function webAnswer(change: Partial<WebSearchAnswer> = {}): WebSearchAnswer {
    return { found: true, rows: [], note: null, block: null, ticket: 'ticket-2', announcement: 'Done.', ...change };
}

function input(): HTMLInputElement {
    return screen.getByLabelText<HTMLInputElement>('Product link or name');
}

function lookUp(text: string): void {
    fireEvent.change(input(), { target: { value: text } });
    fireEvent.click(screen.getByRole('button', { name: 'Look up this product' }));
}

function status(): string {
    return screen.getByTestId('wizard-status').textContent;
}

async function openPreview(change: Partial<ShopPreview> = {}): Promise<void> {
    answer({ '/app/name-search': [{ link: 'https://shop.example/p' }], '/app/shop-probe': [previewResult(change), previewResult(change, 'draft-2')] });
    openWizard();
    lookUp('shop.example/p');
    await screen.findByLabelText('Title');
}

function answerPost(errors: Record<string, string>): MockInstance<typeof router.post> {
    return vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        void options?.onError?.(errors);
    });
}

describe('a link', () => {
    test('opens the preview, with the name and photo to track it under', async () => {
        await openPreview({ imageUrl: 'https://shop.example/a.jpg' });
        const post = answerPost({});

        expect(screen.getByLabelText<HTMLInputElement>('Title').value).toBe('Coffee dark');
        await waitFor(() => {
            expect(document.activeElement?.id).toBe('wizard-step-heading');
        });
        fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'My coffee' } });
        fireEvent.click(screen.getByRole('button', { name: 'Next' }));

        expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products', { draft: 'draft-1', title: 'My coffee', image_url: 'https://shop.example/a.jpg' }]);
    });

    test('is saved once, also when Enter is pressed twice', async () => {
        await openPreview();
        const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
            options?.onStart?.({} as never);
        });
        const form = screen.getByLabelText('Title').closest('form') as HTMLFormElement;

        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(post).toHaveBeenCalledOnce();
    });

    test('a name typed for one page does not move to the next', async () => {
        answer({ '/app/name-search': [{ link: 'https://shop.example/a' }, { link: 'https://shop.example/b' }], '/app/shop-probe': [previewResult(), errorResult('Blocked.'), previewResult({}, 'draft-3')] });
        openWizard();
        lookUp('shop.example/a');
        fireEvent.change(await screen.findByLabelText('Title'), { target: { value: 'Name for page A' } });
        answerPost({ draft: 'Check again.' });
        fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        await screen.findByText('Blocked.');

        lookUp('shop.example/b');

        expect((await screen.findByLabelText<HTMLInputElement>('Title')).value).toBe('Coffee dark');
        expect(screen.queryByTestId('preview-read-again')).toBeNull();
    });

    test('names the product that already follows it', async () => {
        await openPreview({ existingProduct: { id: 'p9', title: 'Old coffee' } });

        expect(screen.getByRole('link', { name: 'Old coffee' }).getAttribute('href')).toBe('/app/products/p9');
    });

    test('at the product limit says so, and the preview stays', async () => {
        await openPreview();
        answerPost({ limit: 'Your plan tracks up to 20 products.' });

        fireEvent.click(screen.getByRole('button', { name: 'Next' }));

        expect(within(screen.getByTestId('product-limit')).getByText('You have used all your free products')).toBeDefined();
        expect(screen.getByLabelText('Title')).toBeDefined();
    });

    test('a preview that is too old is read again, and keeps what was typed', async () => {
        await openPreview();
        const post = answerPost({ draft: 'Check again.' });
        fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'My coffee' } });

        fireEvent.click(screen.getByRole('button', { name: 'Next' }));

        expect(await screen.findByTestId('preview-read-again')).toBeDefined();
        expect(screen.getByLabelText<HTMLInputElement>('Title').value).toBe('My coffee');
        fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        expect(post.mock.calls[1]?.[1]).toMatchObject({ draft: 'draft-2', title: 'My coffee' });
    });

    test('"Start over" gives the input back', async () => {
        await openPreview();

        fireEvent.click(screen.getByRole('button', { name: 'Start over' }));

        await waitFor(() => {
            expect(document.activeElement).toBe(input());
        });
    });

    test('that cannot be read says why, with the form by hand as the way on', async () => {
        answer({ '/app/name-search': [{ link: 'https://shop.example/p' }], '/app/shop-probe': [errorResult('This shop is blocking us.')] });
        openWizard();
        lookUp('shop.example/p');

        expect(await screen.findByText('This shop is blocking us.')).toBeDefined();
        await waitFor(() => {
            expect(document.activeElement?.id).toBe('wizard-probe-error');
        });
        expect(status()).toBe('We could not open that page.');

        fireEvent.click(screen.getByRole('button', { name: 'fill the product in yourself' }));
        expect(screen.getByTestId('manual-product-form')).toBeDefined();
    });
});

describe('a name', () => {
    test('lists what was found, and a pick reads its page', async () => {
        const asked = answer({ '/app/name-search': [found([row('Alpha', { packSize: '650 g', price: '€3.49' }), row('Beta')])], '/app/shop-probe': [previewResult()] });
        openWizard();
        lookUp('peanut butter');

        expect(await screen.findByText('Results for “peanut butter”')).toBeDefined();
        expect(status()).toBe('2 products found.');
        expect(screen.queryByTestId('assistant-hint')).toBeNull();
        expect(screen.getAllByTestId('name-result')[0]?.textContent).toContain('€3.49');

        fireEvent.click(screen.getAllByTestId('name-result')[1] as HTMLElement);
        await screen.findByLabelText('Title');
        expect(JSON.parse(asked.mock.calls[1]?.[1]?.body as string)).toEqual({ url: 'https://shop.example/Beta' });

        // The typed name is still there after "Start over".
        fireEvent.click(screen.getByRole('button', { name: 'Start over' }));
        expect(input().value).toBe('peanut butter');
        expect(screen.getAllByTestId('name-result')).toHaveLength(2);
    });

    test('keeps the list when the picked page cannot be read', async () => {
        answer({ '/app/name-search': [found([row('Alpha')])], '/app/shop-probe': [errorResult('No.')] });
        openWizard();
        lookUp('peanut butter');
        fireEvent.click(await screen.findByTestId('name-result'));

        expect(await screen.findByText('No.')).toBeDefined();
        expect(screen.getByTestId('name-result')).toBeDefined();
    });

    test('that is refused says so at the field, and keeps the earlier results', async () => {
        answer({ '/app/name-search': [found([row('Alpha')]), new Response(JSON.stringify({ errors: { query: ['Too many searches. Wait a minute and try again.'] } }), { status: 422 })] });
        openWizard();
        lookUp('peanut butter');
        await screen.findByTestId('name-result');
        lookUp('jam');

        expect(await screen.findByText('Too many searches. Wait a minute and try again.')).toBeDefined();
        expect(input().getAttribute('aria-invalid')).toBe('true');
        expect(screen.getByText('Results for “peanut butter”')).toBeDefined();
    });

    test('with nothing found points at the web search, and fills the form by hand with the name', async () => {
        answer({ '/app/name-search': [found([])] });
        openWizard();
        lookUp('peanut butter');

        expect((await screen.findByTestId('name-results-empty')).textContent).toContain('Search the web, or paste the product’s link.');
        expect(screen.getByTestId('name-results-paste-link').textContent).toContain('copy the link from the address bar, and paste it in the field above.');

        fireEvent.click(screen.getByRole('button', { name: 'Add it by hand instead' }));
        expect(screen.getByLabelText<HTMLInputElement>('Title').value).toBe('peanut butter');
    });

    test('that was typed but not searched does not fill the form by hand', () => {
        openWizard();
        fireEvent.change(input(), { target: { value: 'typed only' } });

        fireEvent.click(screen.getByRole('button', { name: 'Add it by hand instead' }));

        expect(screen.getByLabelText<HTMLInputElement>('Title').value).toBe('');
    });

    test('says that bol.com did not answer', async () => {
        answer({ '/app/name-search': [found([row('Alpha')], {}, true)] });
        openWizard();
        lookUp('peanut butter');

        expect((await screen.findByTestId('name-results-bol-failed')).textContent).toContain('bol.com did not answer.');
    });

    test('shows a photo, or asks for the one on the supermarket’s page', async () => {
        answer({ '/app/name-search': [found([row('Alpha', { fetchedPhoto: '/photo?signature=1' }), row('Beta', { photo: 'https://b.example/1.jpg' })])] });
        openWizard();
        lookUp('peanut butter');

        expect((await screen.findByTestId('name-result-fetched-photo')).getAttribute('src')).toBe('/photo?signature=1');
        expect(screen.getByTestId('name-result-photo').getAttribute('src')).toBe('https://b.example/1.jpg');

        fireEvent.error(screen.getByTestId('name-result-fetched-photo'));
        expect(screen.queryByTestId('name-result-fetched-photo')).toBeNull();
    });
});

describe('the web search', () => {
    test('lists its results below, and a pick reads that page', async () => {
        const asked = answer({ '/app/name-search': [found([row('Alpha')])], '/app/name-search/web': [webAnswer({ rows: [row('Web')], announcement: 'The web search found one result.' })], '/app/shop-probe': [previewResult()] });
        openWizard();
        lookUp('peanut butter');
        fireEvent.click(await screen.findByTestId('search-the-web'));

        expect(await screen.findByText('From the web')).toBeDefined();
        expect(screen.queryByTestId('search-the-web')).toBeNull();
        expect(status()).toBe('The web search found one result.');
        expect(JSON.parse(asked.mock.calls[1]?.[1]?.body as string)).toEqual({ ticket: 'ticket-1' });
        await waitFor(() => {
            expect(document.activeElement?.id).toBe('web-results-heading');
        });

        fireEvent.click(screen.getAllByTestId('name-result')[1] as HTMLElement);
        await screen.findByLabelText('Title');
        expect(JSON.parse(asked.mock.calls[2]?.[1]?.body as string)).toEqual({ url: 'https://shop.example/Web' });
    });

    test('goes on from the last answer when it failed, so the AI is not asked twice', async () => {
        const asked = answer({ '/app/name-search': [found([])], '/app/name-search/web': [webAnswer({ found: false, note: 'The web search failed. Try again, or paste a link.' })] });
        openWizard();
        lookUp('peanut butter');
        fireEvent.click(await screen.findByTestId('search-the-web'));

        expect((await screen.findByTestId('web-search-note')).textContent).toBe('The web search failed. Try again, or paste a link.');
        await waitFor(() => {
            expect(document.activeElement?.id).toBe('name-results-heading');
        });
        fireEvent.click(screen.getByTestId('search-the-web'));
        await waitFor(() => {
            expect(JSON.parse(asked.mock.calls[2]?.[1]?.body as string)).toEqual({ ticket: 'ticket-2' });
        });
    });

    test('is off, with the reason, when the name is too vague', async () => {
        answer({ '/app/name-search': [found([])], '/app/name-search/web': [webAnswer({ found: false, block: 'Add the brand or the size, and search again.' })] });
        openWizard();
        lookUp('peanut butter');
        fireEvent.click(await screen.findByTestId('search-the-web'));

        expect((await screen.findByTestId('web-search-note')).textContent).toBe('Add the brand or the size, and search again.');
        expect(screen.getByTestId<HTMLButtonElement>('search-the-web').disabled).toBe(true);

        // Another name starts without the reason of the one before.
        lookUp('peanut butter 650 g');
        await waitFor(() => {
            expect(screen.queryByTestId('web-search-note')).toBeNull();
        });
    });

    test('is off for text that was edited since the search', async () => {
        answer({ '/app/name-search': [found([])] });
        openWizard();
        lookUp('peanut butter');
        await screen.findByTestId('search-the-web');

        fireEvent.change(input(), { target: { value: 'jam' } });

        expect(screen.getByTestId<HTMLButtonElement>('search-the-web').disabled).toBe(true);
        expect(screen.getByText('Look up the new text first, then search the web for it.')).toBeDefined();
    });

    test('that answers after another name was searched is dropped', async () => {
        let answerWeb = (_answer: Response): void => undefined;
        const names = [found([row('Alpha')]), { ...found([row('Beta')]), text: 'jam' }];
        vi.stubGlobal('fetch', vi.fn<typeof fetch>(async (path, init) => {
            if (path === '/app/name-search') {
                return Promise.resolve(new Response(JSON.stringify(names.shift())));
            }

            return new Promise((resolve, reject) => {
                answerWeb = resolve;
                init?.signal?.addEventListener('abort', () => {
                    reject(new DOMException('Stopped', 'AbortError'));
                });
            });
        }));
        openWizard();
        lookUp('peanut butter');
        fireEvent.click(await screen.findByTestId('search-the-web'));
        lookUp('jam');
        await screen.findByText('Results for “jam”');
        answerWeb(new Response(JSON.stringify(webAnswer({ rows: [row('Web')] }))));

        await waitFor(() => {
            expect(screen.getByTestId('search-the-web').textContent).toBe('Search the web');
        });
        expect(screen.queryByText('From the web')).toBeNull();
        expect(screen.getAllByTestId('name-result')).toHaveLength(1);
    });

    test('is not there while it is switched off', async () => {
        answer({ '/app/name-search': [found([], { offered: false })] });
        openWizard();
        lookUp('peanut butter');

        expect((await screen.findByTestId('name-results-empty')).textContent).toContain('Paste the product’s link instead.');
        expect(screen.queryByTestId('search-the-web')).toBeNull();
    });
});

describe('the start', () => {
    test('offers Claude and the extension', () => {
        openWizard({ extensionUrl: 'https://store.example' });
        expect(screen.getByTestId('assistant-hint').textContent).toContain('Connect Claude once');
        expect(screen.getByRole('link', { name: /Get it from the Chrome Web Store/ }).getAttribute('href')).toBe('https://store.example');
    });

    test('names an assistant that is connected', () => {
        openWizard({ assistant: 'ChatGPT' });

        expect(screen.getByText('Add products and shops from ChatGPT')).toBeDefined();
        expect(screen.getByTestId('assistant-hint').textContent).toContain('ChatGPT is connected.');
        expect(screen.queryByRole('link', { name: 'Connect Claude' })).toBeNull();
        expect(screen.queryByTestId('extension-hint')).toBeNull();
    });

    test('names shops for the idea the person came from', () => {
        openWizard({ idea: { label: 'Pet food', shops: [{ ...shopNamed('Petshop'), href: 'https://petshop.example', rel: 'noopener noreferrer' }] } });

        expect(within(screen.getByTestId('tracking-idea-hint')).getByRole('link').getAttribute('href')).toBe('https://petshop.example');
    });
});

test('a product by hand says what is wrong with it, and at the limit', () => {
    const post = answerPost({ currency: 'That is not a currency.', limit: 'Your plan tracks up to 20 products.' });
    openWizard({ mode: 'manual' });

    fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Roastery beans' } });
    fireEvent.change(screen.getByLabelText('Currency'), { target: { value: 'ZZZ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/manual', { title: 'Roastery beans', image_url: '', currency: 'ZZZ' }]);
    expect(screen.getByText('That is not a currency.')).toBeDefined();
    expect(screen.getByTestId('product-limit').textContent).toContain('Your plan tracks up to 20 products.');

    fireEvent.click(screen.getByRole('button', { name: 'Paste a shop link instead' }));
    expect(input()).toBeDefined();
    expect(screen.queryByTestId('product-limit')).toBeNull();
});

test('a product by hand is saved once, also when Enter is pressed twice', () => {
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onStart?.({} as never);
    });
    openWizard({ mode: 'manual' });
    fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Roastery beans' } });

    fireEvent.submit(screen.getByTestId('manual-product-form'));
    fireEvent.submit(screen.getByTestId('manual-product-form'));

    expect(post).toHaveBeenCalledOnce();
});

test('going between the link and the form by hand keeps what was typed in both', async () => {
    answer({ '/app/name-search': [found([row('Alpha')])] });
    openWizard();
    lookUp('peanut butter');
    await screen.findByTestId('name-result');

    fireEvent.click(screen.getByRole('button', { name: 'Add it by hand instead' }));
    fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'My peanut butter' } });
    fireEvent.click(screen.getByRole('button', { name: 'Paste a shop link instead' }));
    expect(input().value).toBe('peanut butter');
    expect(screen.getByTestId('name-result')).toBeDefined();

    fireEvent.click(screen.getByRole('button', { name: 'Add it by hand instead' }));
    expect(screen.getByLabelText<HTMLInputElement>('Title').value).toBe('My peanut butter');
});

describe('the steps', () => {
    test('are not to be opened while there is no product', () => {
        openWizard();

        expect(within(screen.getByTestId('wizard-steps')).queryAllByRole('button')).toEqual([]);
        expect(screen.getByText('1. Product').getAttribute('aria-current')).toBe('step');
    });

    test('leaving step 1 by the step list saves the name and photo too', () => {
        const patch = vi.spyOn(router, 'patch').mockImplementation(() => undefined);
        openWizard({ product, shopImages: [{ url: 'https://a.example/1.jpg', shop: shopNamed('Alpha') }] });

        fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Coffee beans' } });
        fireEvent.click(screen.getByRole('button', { name: 'Use the photo from Alpha' }));
        fireEvent.click(screen.getByRole('button', { name: '3. Alerts' }));

        expect(patch.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/details', { title: 'Coffee beans', image_url: 'https://a.example/1.jpg', step: 3 }]);
    });

    test('step 2 lists the shops and offers to add one', () => {
        openWizard({ step: 2, product, shops: { list: [{ id: 's1', shop: shopNamed('Alpha'), price: '€2.49' }], canAdd: true, limit: 4, searchesWeb: false }, shopSuggestions: suggestionsWith() });

        expect(screen.getByTestId('wizard-shop-list').textContent).toContain('Alpha');
        expect(screen.getByTestId('wizard-shop-list').textContent).toContain('€2.49');
        expect(screen.getByLabelText('Add another shop')).toBeDefined();
        expect(screen.queryByTestId('wizard-no-shops')).toBeNull();
    });

    test('step 2 shows the shop limit instead of the form', () => {
        openWizard({ step: 2, product, shops: { list: [{ id: 's1', shop: shopNamed('Alpha'), price: null }], canAdd: false, limit: 4, searchesWeb: false } });

        expect(screen.getByTestId('shop-limit').textContent).toContain('This product is at its shop limit');
        expect(screen.queryByLabelText('Add another shop')).toBeNull();
    });

    test.each([
        [true, 'Add one shop and we search the web for more.'],
        [false, 'Add the shops you buy it at, to compare their prices.'],
    ])('step 2 tells what a first shop does (searches the web: %s)', (searchesWeb, copy) => {
        openWizard({ step: 2, product, shops: { list: [], canAdd: true, limit: 4, searchesWeb }, shopSuggestions: suggestionsWith() });

        expect(screen.getByTestId('wizard-no-shops').textContent).toBe(copy);
    });

    test('a shop added in step 2 starts the search for more', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
            void options?.onSuccess?.({} as never);
        });
        answer({ '/app/shop-probe': [previewResult()] });
        openWizard({ step: 2, product, shops: { list: [], canAdd: true, limit: 4, searchesWeb: true }, shopSuggestions: suggestionsWith() });

        fireEvent.change(screen.getByLabelText('Add another shop'), { target: { value: 'https://shop.example/p' } });
        fireEvent.click(screen.getByRole('button', { name: 'Check price' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Confirm: same product' }));

        expect(post.mock.calls.map(([url]) => url)).toEqual(['/app/products/p1/shops', '/app/products/p1/discovery']);
    });

    test('leaving step 2 stops the request for more shops, which would put its address back', async () => {
        const cancel = vi.fn();
        vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
            options?.onCancelToken?.({ cancel });
            void options?.onSuccess?.({} as never);
        });
        answer({ '/app/shop-probe': [previewResult()] });
        openWizard({ step: 2, product, shops: { list: [], canAdd: true, limit: 4, searchesWeb: true }, shopSuggestions: suggestionsWith() });
        fireEvent.change(screen.getByLabelText('Add another shop'), { target: { value: 'https://shop.example/p' } });
        fireEvent.click(screen.getByRole('button', { name: 'Check price' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Confirm: same product' }));
        expect(cancel).not.toHaveBeenCalled();

        cleanup();

        expect(cancel).toHaveBeenCalledOnce();
    });

    test('step 3 saves the alert, and says what is wrong with it', () => {
        const put = vi.spyOn(router, 'put').mockImplementation((_url, _data, options) => {
            void options?.onError?.({ unit_price_target: 'The target price must be at least 0.0001.' });
        });
        openWizard({ step: 3, product, alert: alertWith({ suggestion: suggestionWith(), proTeaser: true }) });

        fireEvent.click(screen.getByTestId('unit-target-suggestion'));
        expect(status()).toBe('Alert set to 8.');
        fireEvent.click(screen.getByTestId('start-tracking'));

        expect(put.mock.calls[0]?.[0]).toBe('/app/products/p1/alert');
        expect(put.mock.calls[0]?.[1]).toMatchObject({ unit_price_target: '8', kept_suggestion: 'sealed-suggestion' });
        expect(screen.getByText('The target price must be at least 0.0001.')).toBeDefined();
        expect(screen.getByTestId('pro-teaser')).toBeDefined();
    });

    test('step 3 says why there is nothing to suggest', () => {
        openWizard({ step: 3, product, alert: alertWith({ packs: [], suggestion: suggestionWith({ unitTarget: null, reason: 'We could not read a pack size, so we suggest no target.' }) }) });

        expect(screen.getByTestId('alert-suggestion-reason').textContent).toBe('We could not read a pack size, so we suggest no target.');
        expect(screen.queryByTestId('unit-target-suggestion')).toBeNull();
    });
});
