import { router } from '@inertiajs/react';
import { fireEvent, screen } from '@testing-library/react';
import { vi } from 'vitest';
import { renderOnPage } from '@/test/render';
import type { Sharing } from '@/types/product-page';
import { SharingDialog } from './SharingDialog';

const url = 'https://dipcatch.example/p/abc';

const show = (sharing: Sharing, canBuy = true): void => {
    renderOnPage(<SharingDialog productId="p1" sharing={sharing} open onClose={() => undefined} />, { proPitch: sharing.canShare ? null : { canBuy, offersTrial: false, buttonLabel: 'Get Pro' } });
};

test('creates a link and says what came of it', () => {
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        options?.onFlash?.({ message: 'Public link created.' });
    });
    show({ url: null, canShare: true });
    fireEvent.click(screen.getByRole('button', { name: 'Create a public link' }));

    expect(post.mock.calls[0]?.[0]).toBe('/app/products/p1/share-link');
    expect(screen.getByRole('status').textContent).toBe('Public link created.');
});

test('offers Pro instead of a first link to a free account', () => {
    show({ url: null, canShare: false });

    expect(screen.getByTestId('sharing-pro-hint')).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Create a public link' })).toBeNull();
});

test('an account that shared before leaving Pro can still replace or stop its link', () => {
    show({ url, canShare: false });

    expect(screen.queryByTestId('sharing-pro-hint')).toBeNull();
    expect(screen.getByRole('button', { name: 'Replace link' })).toBeDefined();
    expect(screen.getByRole('button', { name: 'Stop sharing' })).toBeDefined();
});

test('replaces or stops the link it shows, after a question', () => {
    const put = vi.spyOn(router, 'put').mockImplementation(() => undefined);
    const stop = vi.spyOn(router, 'delete').mockImplementation(() => undefined);
    const confirm = vi.fn(() => false);
    vi.stubGlobal('confirm', confirm);
    show({ url, canShare: true });

    fireEvent.click(screen.getByRole('button', { name: 'Replace link' }));
    fireEvent.click(screen.getByRole('button', { name: 'Stop sharing' }));
    expect(confirm).toHaveBeenCalledTimes(2);
    expect(put).not.toHaveBeenCalled();
    expect(stop).not.toHaveBeenCalled();

    confirm.mockReturnValue(true);
    fireEvent.click(screen.getByRole('button', { name: 'Replace link' }));
    fireEvent.click(screen.getByRole('button', { name: 'Stop sharing' }));
    expect(put.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/share-link', { url }]);
    expect(stop.mock.calls[0]?.[1]).toMatchObject({ data: { url } });
});

test('password managers leave the link alone', () => {
    show({ url, canShare: true });
    const input = screen.getByLabelText<HTMLInputElement>('Public link');

    expect(input.value).toBe(url);
    expect(input.name).toBe('share-url');
    expect(input.hasAttribute('data-1p-ignore')).toBe(true);
    expect(input.autocomplete).toBe('off');
});
