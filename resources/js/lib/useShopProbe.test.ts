import { act, renderHook, waitFor } from '@testing-library/react';
import { vi } from 'vitest';
import { errorResult, previewResult } from '@/test/addShop';
import { useShopProbe } from './useShopProbe';

type Asked = { body: Record<string, unknown>; signal: AbortSignal; answer: (body: unknown, status?: number) => Promise<void> };

/** Each check waits until the test answers it. */
function holdChecks(): Asked[] {
    const asked: Asked[] = [];

    vi.stubGlobal('fetch', vi.fn<typeof fetch>(async (_url, init) => new Promise((resolve, reject) => {
        const signal = init?.signal as AbortSignal;
        signal.addEventListener('abort', () => {
            reject(new DOMException('Stopped', 'AbortError'));
        });
        asked.push({
            body: JSON.parse(init?.body as string) as Record<string, unknown>,
            signal,
            answer: async (body, status = 200) => act(async () => {
                resolve(new Response(JSON.stringify(body), { status }));
                await Promise.resolve();
            }),
        });
    })));

    return asked;
}

const selectors = { price: '.cost', title: '', image: '', currency: 'EUR' };

test('checks a page for a product, and stops saying so when the answer is there', async () => {
    const asked = holdChecks();
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check(' https://a.example/p ', 7);
    });

    expect(result.current.checking).toBe(true);
    expect(asked[0]?.body).toEqual({ url: 'https://a.example/p', finding_id: 7, product_id: 'p1' });

    await asked[0]?.answer(previewResult());
    await waitFor(() => {
        expect(result.current.checking).toBe(false);
    });
    expect(result.current.result?.state).toBe('preview');
});

test('a late answer never replaces a newer one', async () => {
    const asked = holdChecks();
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check('https://slow.example/p');
    });
    act(() => {
        result.current.check('https://fast.example/p');
    });
    expect(asked[0]?.signal.aborted).toBe(true);

    await asked[1]?.answer(errorResult('fast'));
    await asked[0]?.answer(errorResult('slow'));

    await waitFor(() => {
        expect(result.current.result).toEqual(errorResult('fast'));
    });
    expect(result.current.url).toBe('https://fast.example/p');
});

test('stopping a check leaves nothing behind, also when its answer still comes', async () => {
    const asked = holdChecks();
    const { result, unmount } = renderHook(() => useShopProbe({ productId: null }));

    act(() => {
        result.current.check('https://a.example/p');
    });
    act(() => {
        result.current.reset();
    });
    await asked[0]?.answer(previewResult());

    expect(result.current).toMatchObject({ checking: false, result: null, url: '' });

    act(() => {
        result.current.check('https://b.example/p');
    });
    unmount();
    expect(asked[1]?.signal.aborted).toBe(true);
});

test('the selectors form stays while they are tried, with what is wrong by field', async () => {
    const asked = holdChecks();
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check('https://a.example/p');
    });
    await asked[0]?.answer({ state: 'manual_selector', message: null });
    await waitFor(() => {
        expect(result.current.result?.state).toBe('manual_selector');
    });

    act(() => {
        result.current.submitSelectors(selectors);
    });
    expect(asked[1]?.body).toMatchObject({ url: 'https://a.example/p', selectors: { price: '.cost' }, currency: 'EUR' });
    expect(result.current).toMatchObject({ checking: true, result: { state: 'manual_selector' } });

    await asked[1]?.answer({ errors: { 'selectors.price': ['Too long.'] } }, 422);
    await waitFor(() => {
        expect(result.current.errors).toEqual({ price: 'Too long.' });
    });
    expect(result.current).toMatchObject({ checking: false, result: { state: 'manual_selector' } });
});

test('a variant or selectors keep the suggestion the page comes from', async () => {
    const asked = holdChecks();
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check('https://a.example/p', 7);
    });
    act(() => {
        result.current.chooseVariant('a');
    });
    act(() => {
        result.current.submitSelectors(selectors);
    });

    expect(asked[1]?.body).toEqual({ url: 'https://a.example/p', finding_id: 7, variant_key: 'a', product_id: 'p1' });
    expect(asked[2]?.body).toMatchObject({ finding_id: 7, selectors: { price: '.cost' } });
    expect(asked[2]?.body).not.toHaveProperty('variant_key');
});

test('goes back from a picked variant to all of them without asking the shop again', async () => {
    const asked = holdChecks();
    const variants = [{ key: 'a', label: '3 kg', description: '' }, { key: 'b', label: '10 kg', description: '' }];
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check('https://a.example/p');
    });
    await asked[0]?.answer({ ...previewResult({ variantPicked: true, variantKey: 'b' }), variants });
    await waitFor(() => {
        expect(result.current.checking).toBe(false);
    });
    act(() => {
        result.current.chooseAnother();
    });

    expect(result.current.result).toEqual({ state: 'variant_chooser', variants, chosen: 'b' });
    expect(asked).toHaveLength(1);

    act(() => {
        result.current.chooseVariant('a');
    });
    expect(asked[1]?.body).toMatchObject({ url: 'https://a.example/p', variant_key: 'a' });
});

test('a check that fails says so in place, and can be done again', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
    const asked = holdChecks();
    const { result } = renderHook(() => useShopProbe({ productId: 'p1' }));

    act(() => {
        result.current.check('https://a.example/p');
    });
    await asked[0]?.answer('', 500);
    await waitFor(() => {
        expect(result.current.result).toMatchObject({ state: 'error', error: { code: 'request_failed' } });
    });

    act(() => {
        result.current.again();
    });
    expect(asked[1]?.body).toEqual(asked[0]?.body);
});
