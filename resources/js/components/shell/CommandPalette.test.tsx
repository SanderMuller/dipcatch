import { router } from '@inertiajs/react';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { answerWith, renderOnPage, testUser } from '@/test/render';
import { CommandPalette } from './CommandPalette';

const nothing = { products: [], shops: [], categories: [] };
const found = {
    products: [{ id: 'p1', title: 'Protein bar', image: null, detail: '€1.99 · supspace.nl' }],
    shops: [{ host: 'supspace.nl', name: 'supspace.nl', favicon: '/f.ico', isNamed: false }],
    categories: [{ key: 'pets', label: 'Pets' }],
};

async function openPalette(): Promise<HTMLElement> {
    await userEvent.keyboard('{Meta>}k{/Meta}');

    return screen.findByTestId('command-input');
}

test('it asks the server nothing until the search opens', async () => {
    const fetch = answerWith(nothing);
    renderOnPage(<CommandPalette />);
    expect(fetch).not.toHaveBeenCalled();

    await openPalette();
    await waitFor(() => {
        expect(fetch).toHaveBeenCalledTimes(1);
    });
});

test('the field has focus at once, and password managers leave it alone', async () => {
    answerWith(nothing);
    renderOnPage(<CommandPalette />);
    const input = await openPalette();

    await waitFor(() => {
        expect(document.activeElement).toBe(input);
    });
    expect(input.getAttribute('autocomplete')).toBe('off');
    expect(input.hasAttribute('data-1p-ignore')).toBe(true);
});

test.each([
    ['claude', 'Connections'],
    ['wachtwoord', 'Security'],
    ['by hand', 'Add a product by hand'],
    ['theme', 'Appearance'],
    ['winkels', 'Supported shops'],
    ['groceries', 'Shopping list'],
])('"%s" finds the page %s', async (term, page) => {
    answerWith(nothing);
    renderOnPage(<CommandPalette />);
    await userEvent.type(await openPalette(), term);

    expect((await screen.findByTestId('command-group-pages')).textContent).toContain(page);
});

test('each kind of result has its own heading, and a kind without results has none', async () => {
    answerWith(found);
    renderOnPage(<CommandPalette />);
    await openPalette();

    await screen.findByTestId('command-group-products');
    expect(screen.getAllByTestId(/^command-group-/).map((group) => group.getAttribute('aria-label'))).toEqual(['Pages', 'Shops', 'Categories', 'Products']);
    expect(screen.getByTestId('command-shop').textContent).toContain('Your products at this shop');
});

test('a search with nothing in it points to support', async () => {
    answerWith(nothing);
    renderOnPage(<CommandPalette />);
    await userEvent.type(await openPalette(), 'xyzzy');

    expect((await screen.findByTestId('command-empty-support')).getAttribute('href')).toBe('/app/support');
    expect(screen.queryByTestId('command-group-pages')).toBeNull();
});

test('Upgrade to Pro shows only to someone who can buy it', async () => {
    answerWith(nothing);
    const { unmount } = renderOnPage(<CommandPalette />, { auth: { user: { ...testUser, canUpgrade: true } } });
    await openPalette();
    await screen.findByText('Upgrade to Pro');
    expect(screen.getByTestId('command-group-pages').textContent).toContain('Plan & billingUpgrade to Pro');
    unmount();

    renderOnPage(<CommandPalette />);
    await openPalette();
    expect(screen.queryByText('Upgrade to Pro')).toBeNull();
});

test('the first Escape closes it', async () => {
    answerWith(nothing);
    renderOnPage(<CommandPalette />);
    await openPalette();
    await userEvent.keyboard('{Escape}');

    await waitFor(() => {
        expect(screen.queryByTestId('command-input')).toBeNull();
    });
});

test('an empty search counts once, also when the search is opened again', async () => {
    vi.useFakeTimers();

    try {
        const fetch = answerWith(nothing);
        renderOnPage(<CommandPalette />);
        const logged = (): number => fetch.mock.calls.filter(([url]) => url === '/app/search/empty').length;

        for (let opened = 1; opened <= 2; opened++) {
            fireEvent.click(screen.getByTestId('app-search-bar'));
            await vi.advanceTimersByTimeAsync(300);
            fireEvent.change(screen.getByTestId('command-input'), { target: { value: 'xyzzy' } });
            await vi.advanceTimersByTimeAsync(3000);
            expect(logged()).toBe(1);

            fireEvent.click(screen.getByRole('button', { name: 'Close' }));
            await vi.advanceTimersByTimeAsync(500);
        }
    } finally {
        vi.useRealTimers();
    }
});

test('the arrow keys and Enter work before anything is typed', async () => {
    answerWith(nothing);
    const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);
    renderOnPage(<CommandPalette />);
    const input = await openPalette();
    await waitFor(() => {
        expect(input.getAttribute('aria-activedescendant')).not.toBeNull();
    });
    const first = input.getAttribute('aria-activedescendant');

    await userEvent.keyboard('{ArrowDown}');
    expect(input.getAttribute('aria-activedescendant')).not.toBe(first);
    await userEvent.keyboard('{Enter}');

    expect(visit).toHaveBeenCalledExactlyOnceWith('/app/products');
});
