import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { vi } from 'vitest';
import { catalogueRow, suggestionsWith, webRow } from '@/test/addShop';
import type { ShopSuggestionsData } from '@/types/add-shop';
import { ShopSuggestions } from './ShopSuggestions';

const running = (change: Partial<ShopSuggestionsData['discovery']> = {}): ShopSuggestionsData => suggestionsWith({ discovery: { running: true, queuedAt: 100, startedSecondsAgo: 0, ...change } });

const noop = (): void => undefined;

function list(suggestions: ShopSuggestionsData | null | undefined, props: Partial<Parameters<typeof ShopSuggestions>[0]> = {}): React.ReactElement {
    return <ShopSuggestions productId="p1" suggestions={suggestions} onAccept={noop} {...props} />;
}

afterEach(() => {
    vi.useRealTimers();
});

test('starts closed with the count of both lists, or open in the add-shop form', () => {
    const data = suggestionsWith({ catalogue: [catalogueRow('Spar')], web: [webRow(1, 'Beans')] });
    const { unmount } = render(list(data));

    expect(screen.getByRole('button', { name: /Also sold at\s*2/ }).getAttribute('aria-expanded')).toBe('false');
    expect(screen.queryByText('Spar')).toBeNull();
    unmount();

    render(list(data, { expanded: true }));
    expect(screen.getByRole('button', { name: /Also sold at/ }).getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByRole('button', { name: 'Add Spar' })).toBeDefined();
});

test('"Add" hands the page on, with the web suggestion it comes from', () => {
    const onAccept = vi.fn();
    render(list(suggestionsWith({ catalogue: [catalogueRow('Spar')], web: [webRow(7, 'Beans')] }), { expanded: true, onAccept }));

    fireEvent.click(screen.getByRole('button', { name: 'Add Spar' }));
    fireEvent.click(screen.getByRole('button', { name: 'Add Beans' }));

    expect(onAccept.mock.calls).toEqual([[{ url: 'https://spar.example/p/1' }], [{ url: 'https://beans.example/p/1', findingId: 7 }]]);
});

test('a shop DipCatch cannot price is kept as a link instead', () => {
    const post = vi.spyOn(router, 'post').mockImplementation((_url, _data, options) => {
        void options?.onSuccess?.({} as never);
    });
    const onAdded = vi.fn();
    render(list(suggestionsWith({ catalogue: [catalogueRow('Plus', { trackable: false })] }), { expanded: true, onAdded }));

    expect(screen.getByText('not trackable yet')).toBeDefined();
    expect(screen.queryByRole('button', { name: 'Add Plus' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Add as link Plus' }));

    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/app/products/p1/suggestions/link', { chain: 'plus', external_id: '1' }]);
    expect(onAdded).toHaveBeenCalledOnce();
});

test('says there is nothing only in the form, once the search is done, and with a usable dataset', () => {
    const text = /No shop suggestions for this product/;
    const { rerender } = render(list(suggestionsWith()));
    expect(screen.queryByText(text)).toBeNull();

    rerender(list(running(), { explainEmpty: true }));
    expect(screen.queryByText(text)).toBeNull();

    rerender(list(suggestionsWith({ catalogueUsable: false }), { explainEmpty: true }));
    expect(screen.queryByText(text)).toBeNull();

    rerender(list(suggestionsWith(), { explainEmpty: true }));
    expect(screen.getByText(text)).toBeDefined();
});

test('the list stays while its prop loads again', () => {
    const { rerender } = render(list(suggestionsWith({ catalogue: [catalogueRow('Spar')] }), { expanded: true }));

    rerender(list(undefined, { expanded: true }));

    expect(screen.getByRole('button', { name: 'Add Spar' })).toBeDefined();
});

test('hiding a row or a shop asks for this list only, and a shop only after a question', async () => {
    const post = vi.spyOn(router, 'post').mockReturnValue(undefined);
    render(list(suggestionsWith({ catalogue: [catalogueRow('Lidl', { hideName: 'Lidl short' })], web: [webRow(7, 'Beans')] }), { expanded: true }));

    fireEvent.click(screen.getByRole('button', { name: 'Hide Beans' }));
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Hide for this product' }));
    expect(post.mock.calls[0]?.[0]).toBe('/app/products/p1/findings/7/dismiss');
    expect(post.mock.calls[0]?.[2]).toMatchObject({ only: ['shopSuggestions'], preserveScroll: true });

    fireEvent.click(screen.getByRole('button', { name: 'Hide Lidl short' }));
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Don’t suggest Lidl short' }));
    expect(post).toHaveBeenCalledOnce();

    const dialog = await screen.findByRole('dialog', { name: 'Stop suggesting Lidl short?' });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Don’t suggest' }));
    expect(post.mock.calls[1]?.slice(0, 2)).toEqual(['/app/hidden-shops', { host: 'lidl.example' }]);
    expect(post.mock.calls[1]?.[2]).toMatchObject({ only: ['shopSuggestions'] });
});

test('announces the search and its result', () => {
    const { rerender } = render(list(running()));
    const status = screen.getByRole('status');
    expect(status.textContent).toBe('Looking for more shops…');

    rerender(list(suggestionsWith({ web: [webRow(1, 'Beans')] })));
    expect(status.textContent).toBe('Found 1 more shop on the web.');
});

describe('while the search runs', () => {
    /** In view, which happy-dom cannot know. */
    function show(visible = true): void {
        vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue(visible ? new DOMRect(0, 0, 100, 100) : new DOMRect(0, 0, 0, 0));
    }

    function countReloads(): () => number {
        const reload = vi.spyOn(router, 'reload').mockImplementation((options) => {
            expect(options?.only).toEqual(['shopSuggestions']);
            options?.onFinish?.({} as never);
        });

        return () => reload.mock.calls.length;
    }

    const wait = (seconds: number): void => {
        act(() => {
            vi.advanceTimersByTime(seconds * 1000);
        });
    };

    beforeEach(() => {
        vi.useFakeTimers();
    });

    test('loads the list often at first, then less, then not, and leaves a plain line', () => {
        show();
        const reloads = countReloads();
        render(list(running()));

        wait(60);
        expect(reloads()).toBe(20);
        expect(screen.getByTestId('web-discovery-bar')).toBeDefined();

        wait(60);
        expect(reloads()).toBe(24);

        wait(200);
        const asked = reloads();
        expect(asked).toBeLessThanOrEqual(36);
        expect(screen.queryByTestId('web-discovery-bar')).toBeNull();
        expect(screen.getByTestId('web-discovery-running').textContent).toContain('Looking for more shops…');

        wait(600);
        expect(reloads()).toBe(asked);
    });

    test('stops when the search is done, and starts over for the next one', () => {
        show();
        const reloads = countReloads();
        const { rerender } = render(list(running()));
        wait(301);
        const first = reloads();

        // An added shop queued another search while the first still ran.
        rerender(list(running({ queuedAt: 500 })));
        wait(3);
        expect(reloads()).toBe(first + 1);

        rerender(list(suggestionsWith()));
        wait(60);
        expect(reloads()).toBe(first + 1);
        expect(screen.queryByTestId('web-discovery-running')).toBeNull();
    });

    test('does not load while nobody can see it', () => {
        show(false);
        const reloads = countReloads();
        render(list(running()));

        wait(30);

        expect(reloads()).toBe(0);
    });

    test('the bar picks up where the search is, with the count found so far', () => {
        show();
        countReloads();
        render(list({ ...running({ startedSecondsAgo: 40 }), web: [webRow(1, 'Beans')] }));

        wait(1);

        expect(screen.getByTestId('web-discovery-bar').style.width).toBe('72%');
        expect(screen.getByText(/1 shop found so far/)).toBeDefined();
    });
});
